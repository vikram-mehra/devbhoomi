<?php

namespace App\Services\Courier\Support;

use App\Enums\ShipmentStatus;

class StatusMapper
{
    public static function delhivery(string $statusName, ?string $statusType = null): string
    {
        $name = strtolower(trim($statusName));
        $type = strtoupper(trim((string) $statusType));

        if ($type === 'DL' && ! str_contains($name, 'rto')) {
            return ShipmentStatus::DELIVERED;
        }
        if ($type === 'RT' || str_contains($name, 'rto') || str_contains($name, 'return')) {
            return ShipmentStatus::RTO;
        }
        if ($type === 'CN' || str_contains($name, 'cancel')) {
            return ShipmentStatus::CANCELLED;
        }
        if (str_contains($name, 'out for delivery') || str_contains($name, 'ofd')) {
            return ShipmentStatus::OUT_FOR_DELIVERY;
        }
        if (str_contains($name, 'picked') || $type === 'UD') {
            return str_contains($name, 'not picked') ? ShipmentStatus::MANIFESTED : ShipmentStatus::PICKED_UP;
        }
        if (str_contains($name, 'dispatched') || str_contains($name, 'transit') || str_contains($name, 'in transit')) {
            return ShipmentStatus::IN_TRANSIT;
        }
        if (str_contains($name, 'manifest') || str_contains($name, 'scheduled')) {
            return str_contains($name, 'pickup') ? ShipmentStatus::PICKUP_SCHEDULED : ShipmentStatus::MANIFESTED;
        }
        if (str_contains($name, 'fail')) {
            return ShipmentStatus::FAILED;
        }

        return $name !== '' ? ShipmentStatus::IN_TRANSIT : ShipmentStatus::CREATED;
    }

    public static function bluedart(string $statusName, ?string $statusType = null): string
    {
        $name = strtoupper(trim($statusName.' '.$statusType));

        if (str_contains($name, 'DELIVERED') && ! str_contains($name, 'UNDELIVERED')) {
            return ShipmentStatus::DELIVERED;
        }
        if (str_contains($name, 'RTO') || str_contains($name, 'RETURN')) {
            return ShipmentStatus::RTO;
        }
        if (str_contains($name, 'CANCEL')) {
            return ShipmentStatus::CANCELLED;
        }
        if (str_contains($name, 'OUT FOR DELIVERY') || str_contains($name, 'OFD')) {
            return ShipmentStatus::OUT_FOR_DELIVERY;
        }
        if (str_contains($name, 'SHIPMENT IN TRANSIT') || str_contains($name, 'IN TRANSIT') || str_contains($name, 'TRANSIT')) {
            return ShipmentStatus::IN_TRANSIT;
        }
        if (str_contains($name, 'PICKED') || str_contains($name, 'PICKUP')) {
            return ShipmentStatus::PICKED_UP;
        }
        if (str_contains($name, 'MANIFEST')) {
            return ShipmentStatus::MANIFESTED;
        }

        return $name !== '' ? ShipmentStatus::IN_TRANSIT : ShipmentStatus::CREATED;
    }

    public static function shadowfax(string $statusName, ?string $statusType = null): string
    {
        // $statusName is the display text ("Received At Forward Hub"), $statusType the
        // status code ("recd_at_fwd_hub"). Underscores become spaces so both match.
        $name = strtolower(trim(str_replace('_', ' ', $statusName.' '.$statusType)));
        $words = ' '.preg_replace('/[^a-z0-9]+/', ' ', $name).' ';

        // Returns first: "RTS Delivered" / "RTO Delivered" means it went back to us,
        // so it must never count as delivered to the customer.
        if (preg_match('/ (rto|rts) /', $words) || str_contains($name, 'return')) {
            return ShipmentStatus::RTO;
        }
        if (str_contains($name, 'cancel')) {
            return ShipmentStatus::CANCELLED;
        }
        if (str_contains($name, 'undelivered')) {
            return ShipmentStatus::IN_TRANSIT; // failed attempt, still with the courier
        }
        if (str_contains($name, 'delivered')) {
            return ShipmentStatus::DELIVERED;
        }
        if (str_contains($name, 'out for delivery') || preg_match('/ (ofd|ofe) /', $words)) {
            return ShipmentStatus::OUT_FOR_DELIVERY;
        }
        if (str_contains($name, 'not picked') || str_contains($name, 'pickup pending') || str_contains($name, 'pickup scheduled')
            || str_contains($name, 'out for pickup') || str_contains($name, 'assigned for seller pickup')
            || str_contains($name, 'assigned for pickup') || preg_match('/ ofp /', $words) || trim($name) === 'new new' || trim($name) === 'new') {
            return ShipmentStatus::PICKUP_SCHEDULED;
        }
        if (str_contains($name, 'picked') || str_contains($name, 'pickup done')) {
            return ShipmentStatus::PICKED_UP;
        }
        if (str_contains($name, 'manifest')) {
            return ShipmentStatus::MANIFESTED;
        }
        if (str_contains($name, 'fail')) {
            return ShipmentStatus::FAILED;
        }
        if (str_contains($name, 'transit') || str_contains($name, 'dispatched') || str_contains($name, 'inscan')
            || str_contains($name, 'received') || preg_match('/ recd /', $words) || str_contains($name, 'hub')) {
            return ShipmentStatus::IN_TRANSIT;
        }

        return $name !== '' ? ShipmentStatus::IN_TRANSIT : ShipmentStatus::CREATED;
    }
}
