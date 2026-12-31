<?php
declare(strict_types=1);

function allowed_next_statuses(string $current): array
{
    return match ($current) {
        'REQUESTED' => ['ACCEPTED', 'REJECTED', 'CANCELLED'],
        'ACCEPTED' => ['ASSIGNED', 'CANCELLED'],
        'ASSIGNED' => ['PICKED_UP', 'CANCELLED'],
        'PICKED_UP' => ['IN_TRANSIT'],
        'IN_TRANSIT' => ['OUT_FOR_DELIVERY'],
        'OUT_FOR_DELIVERY' => ['DELIVERED'],
        default => [],
    };
}

function can_transition(string $from, string $to): bool
{
    return in_array($to, allowed_next_statuses($from), true);
}

function shipment_status_label(string $status): string
{
    return str_replace('_', ' ', $status);
}
