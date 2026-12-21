<?php

declare(strict_types=1);

namespace App\Exception;

use RuntimeException;

/**
 * Thrown by PublicChatStore::appendMessage() when a guard evaluated inside the
 * write lock rejects the message (slow-mode, mute, etc.). The controller turns
 * the payload into the HTTP response.
 */
final class PublicChatGuardException extends RuntimeException
{
    /**
     * @param array{status: int, body: array<string, mixed>} $payload
     */
    public function __construct(public readonly array $payload)
    {
        parent::__construct('public_chat_guard');
    }
}
