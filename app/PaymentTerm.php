<?php

namespace App;

use Carbon\CarbonImmutable;

enum PaymentTerm: string
{
    case Cod = 'COD';
    case Downpayment = 'Downpayment';
    case Days15 = '15 days';
    case Days30 = '30 days';
    case Days45 = '45 days';
    case Days60 = '60 days';

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(fn (self $term): string => $term->value, self::cases());
    }

    public static function downpaymentInCents(int $totalInCents): int
    {
        return intdiv($totalInCents + 1, 2);
    }

    public function requiredBeforeDeliveryInCents(int $totalInCents): ?int
    {
        return match ($this) {
            self::Cod => $totalInCents,
            self::Downpayment => self::downpaymentInCents($totalInCents),
            self::Days15, self::Days30, self::Days45, self::Days60 => null,
        };
    }

    public function dueDateFor(string $deliveryDate): ?string
    {
        $days = match ($this) {
            self::Cod => 0,
            self::Downpayment => null,
            self::Days15 => 15,
            self::Days30 => 30,
            self::Days45 => 45,
            self::Days60 => 60,
        };

        return $days === null ? null : CarbonImmutable::parse($deliveryDate)->addDays($days)->toDateString();
    }

    public function hasAutomaticDueDate(): bool
    {
        return $this !== self::Downpayment;
    }
}
