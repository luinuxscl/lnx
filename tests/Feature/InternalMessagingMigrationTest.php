<?php

use Illuminate\Support\Facades\Schema;

it('runs all migrations on a clean database without support tables', function () {
    expect(Schema::hasTable('users'))->toBeTrue()
        ->and(Schema::hasTable('support_tickets'))->toBeFalse()
        ->and(Schema::hasTable('support_messages'))->toBeFalse()
        ->and(Schema::hasTable('support_attachments'))->toBeFalse()
        ->and(Schema::hasTable('support_status_changes'))->toBeFalse();
});

it('runs internal messaging create and drop migrations without support tables', function () {
    $create = require database_path('migrations/2026_10_04_193235_create_internal_messaging_tables.php');
    $drop = require database_path('migrations/2026_10_14_120000_drop_internal_messaging_tables.php');

    $create->up();

    expect(Schema::hasTable('internal_conversations'))->toBeTrue()
        ->and(Schema::hasColumn('internal_conversations', 'support_ticket_id'))->toBeTrue()
        ->and(Schema::hasTable('internal_messages'))->toBeTrue()
        ->and(Schema::hasColumn('internal_messages', 'support_message_id'))->toBeTrue();

    $create->down();

    expect(Schema::hasTable('internal_conversations'))->toBeFalse()
        ->and(Schema::hasTable('internal_messages'))->toBeFalse();

    $drop->down();

    expect(Schema::hasTable('internal_conversations'))->toBeTrue()
        ->and(Schema::hasColumn('internal_conversations', 'support_ticket_id'))->toBeTrue()
        ->and(Schema::hasTable('internal_messages'))->toBeTrue()
        ->and(Schema::hasColumn('internal_messages', 'support_message_id'))->toBeTrue();

    $drop->up();

    expect(Schema::hasTable('internal_conversations'))->toBeFalse()
        ->and(Schema::hasTable('internal_messages'))->toBeFalse();
});
