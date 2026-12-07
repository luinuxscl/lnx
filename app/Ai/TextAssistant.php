<?php

namespace App\Ai;

use App\Ai\Agents\TextAssistantAgent;
use Illuminate\Validation\Rule;
use Throwable;

/**
 * Reusable text assistant: improve, summarize or translate a single text.
 *
 * It only ever receives the explicit source text, selected action and target
 * language. It never reads other form fields. Input size, action and language
 * are validated server-side, the output is capped by the agent and every call
 * goes through {@see AiGateway}, so the shared allowlist, quota and usage
 * recording apply unchanged. Failures are reduced to a secret-free category
 * and the original text is left untouched.
 */
class TextAssistant
{
    /**
     * Supported actions.
     *
     * @var list<string>
     */
    public const ACTIONS = ['improve', 'summarize', 'translate', 'support'];

    /**
     * Email drafting actions. They are kept out
     * of {@see self::ACTIONS} so the generic demo and form rules do not list
     * them; {@see self::run()} accepts both sets.
     *
     * @var list<string>
     */
    public const EMAIL_ACTIONS = ['email_rewrite', 'email_shorten', 'email_formal', 'email_friendly', 'email_subjects', 'email_review'];

    public function __construct(
        private readonly AiGateway $gateway,
        private readonly AiErrorCategorizer $categorizer,
    ) {}

    /**
     * The supported actions.
     *
     * @return list<string>
     */
    public function actions(): array
    {
        return self::ACTIONS;
    }

    /**
     * The email drafting actions.
     *
     * @return list<string>
     */
    public function emailActions(): array
    {
        return self::EMAIL_ACTIONS;
    }

    /**
     * The allowed target languages, in a stable order.
     *
     * @return list<string>
     */
    public function languages(): array
    {
        $languages = config('lnx_ai.text_assistant.languages', ['es', 'en']);
        $languages = is_array($languages) ? $languages : [];

        $normalized = [];

        foreach ($languages as $language) {
            if (is_string($language) && trim($language) !== '') {
                $normalized[] = trim($language);
            }
        }

        return array_values(array_unique($normalized));
    }

    /**
     * A human-readable name for a target language, used in the prompt.
     */
    public function languageLabel(string $language): string
    {
        return match ($language) {
            'es' => 'Spanish',
            'en' => 'English',
            default => $language,
        };
    }

    /**
     * Maximum accepted input length in characters.
     */
    public function maxInputChars(): int
    {
        return max(1, (int) config('lnx_ai.text_assistant.max_input_chars', 8000));
    }

    /**
     * Whether the assistant can run against the current configuration.
     */
    public function isReady(): bool
    {
        return $this->gateway->isReady();
    }

    /**
     * Server-side validation rules, reusable by any caller.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'text' => ['required', 'string', 'max:'.$this->maxInputChars()],
            'action' => ['required', 'string', Rule::in($this->actions())],
            'language' => ['nullable', 'string', Rule::in($this->languages()), 'required_if:action,translate'],
        ];
    }

    /**
     * Run the requested action and return a secret-free result.
     *
     * @param  string  $action  one of {@see self::ACTIONS}
     * @return array{status: string, category: string, text: string|null}
     */
    public function run(string $text, string $action, ?string $language): array
    {
        if (! in_array($action, [...$this->actions(), ...$this->emailActions()], true)) {
            throw new \InvalidArgumentException("Unsupported text assistant action [{$action}].");
        }

        $language = $action === 'translate' ? $language : null;

        if ($language !== null && ! in_array($language, $this->languages(), true)) {
            throw new \InvalidArgumentException("Unsupported text assistant language [{$language}].");
        }

        if (! $this->isReady()) {
            return $this->error(AiErrorCategorizer::NOT_CONFIGURED);
        }

        try {
            $agent = new TextAssistantAgent;

            $response = $this->gateway->prompt(
                $agent,
                $this->prompt($text, $action, $language),
                application: 'text_assistant',
                reservedTokens: $agent->maxTokens(),
                timeout: $agent->timeout(),
            );

            return [
                'status' => 'success',
                'category' => AiErrorCategorizer::OK,
                'text' => trim($response->text),
            ];
        } catch (Throwable $exception) {
            return $this->error($this->categorizer->categorize($exception));
        }
    }

    /**
     * Rules shared by the email rewriting actions. Template variables written as
     * {{key}} or {{key|default}} are merge tags and must survive untouched.
     */
    private const EMAIL_RULES = 'Return only the resulting email body as plain text, no subject line unless the source has one. Keep every {{variable}} and {{variable|default}} placeholder exactly as written. Preserve the original language. Do not invent facts, prices, dates or commitments.';

    /**
     * Build the delimited prompt sent to the model.
     */
    protected function prompt(string $text, string $action, ?string $language): string
    {
        $instruction = match ($action) {
            'summarize' => 'Summarize the text concisely, preserving its key ideas.',
            'translate' => 'Translate the text into '.$this->languageLabel((string) $language).'.',
            'support' => 'Improve this support request and suggest a short title. Return exactly two lines: Title: <title> and Description: <improved text>. Preserve the original language. Do not invent facts, steps, causes or outcomes.',
            'email_rewrite' => 'Rewrite this email to be clearer, more correct and professional, preserving its meaning. '.self::EMAIL_RULES,
            'email_shorten' => 'Shorten this email, keeping every key point and the call to action. '.self::EMAIL_RULES,
            'email_formal' => 'Rewrite this email in a more formal and respectful tone, preserving its meaning. '.self::EMAIL_RULES,
            'email_friendly' => 'Rewrite this email in a warmer, friendlier and closer tone, preserving its meaning. '.self::EMAIL_RULES,
            'email_subjects' => 'Suggest exactly three alternative subject lines for this email, one per line, with no numbering, quotes or extra text. Each at most 70 characters. Preserve the original language and any {{variable}} placeholders only if they already appear in the text.',
            'email_review' => 'Review this email before it is sent. List at most five concrete issues or improvements (unclear ask, tone, length, spam-like wording, missing greeting or sign-off), one per line starting with "- ". If it looks fine, answer exactly "- Sin observaciones" in Spanish or "- No issues" in English matching the email language. Do not rewrite the email.',
            default => 'Rewrite the text to be clearer and more correct, preserving its meaning.',
        };

        return $instruction."\n\n<text>\n".$text."\n</text>";
    }

    /**
     * Build a failure result with no text.
     *
     * @return array{status: string, category: string, text: string|null}
     */
    protected function error(string $category): array
    {
        return [
            'status' => 'error',
            'category' => $category,
            'text' => null,
        ];
    }
}
