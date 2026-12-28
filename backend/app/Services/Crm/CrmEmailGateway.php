<?php

namespace App\Services\Crm;

/**
 * Reserved integration boundary for future outbound email delivery.
 * No fake "email sent" state is simulated without a configured provider.
 */
interface CrmEmailGateway
{
    public function send(string $to, string $subject, string $body, array $metadata = []): array;
}
