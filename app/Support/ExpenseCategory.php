<?php

namespace App\Support;

/**
 * Expense types offered on the expense forms (web and mobile). The stored value is the case's backing string;
 * values kept from the old list (transport, fuel, meals, permits) keep their key so existing bills still match.
 */
enum ExpenseCategory: string
{
    case Purchase = 'purchase';
    case AssetPurchase = 'asset_purchase';
    case Transportation = 'transport';
    case Fuel = 'fuel';
    case Wages = 'wages';
    case FoodRefreshment = 'meals';
    case Parking = 'parking';
    case PermitFee = 'permits';
    case Other = 'other';

    /**
     * Keys from the previous list, renamed by the 2026_12_13 expense categories migration.
     *
     * @var array<string, string>
     */
    public const LEGACY_KEYS = [
        'materials' => 'purchase',
        'tools' => 'asset_purchase',
        'labor' => 'wages',
        'miscellaneous' => 'other',
    ];

    public function label(): string
    {
        return match ($this) {
            self::Purchase => 'Purchase (Materials / Fuel / Rental)',
            self::AssetPurchase => 'Asset Purchase (Tools, Equipment & Vehicle)',
            self::Transportation => 'Transportation & Delivery',
            self::Fuel => 'Fuel (Vehicle)',
            self::Wages => 'Wages',
            self::FoodRefreshment => 'Food & Refreshment',
            self::Parking => 'Parking',
            self::PermitFee => 'Permit Fee',
            self::Other => 'Other Expense',
        };
    }

    /**
     * Fuel is always for a vehicle.
     */
    public function requiresVehicle(): bool
    {
        return $this === self::Fuel;
    }

    /**
     * Parking is charged to either a project or a vehicle (exactly one).
     */
    public function requiresProjectOrVehicle(): bool
    {
        return $this === self::Parking;
    }

    /**
     * Wages need the party's name so Accounts can post them to the right ledger.
     */
    public function requiresPartyName(): bool
    {
        return $this === self::Wages;
    }

    /**
     * Purchase and Asset Purchase expenses sync to Zoho Books Bills instead of Zoho Expenses.
     */
    public function syncsAsZohoBill(): bool
    {
        return $this === self::Purchase || $this === self::AssetPurchase;
    }

    /**
     * Label for a stored value, including keys from the previous list.
     */
    public static function labelFor(?string $value): string
    {
        $value = self::LEGACY_KEYS[$value] ?? $value;

        return self::tryFrom((string) $value)?->label() ?? ucfirst(str_replace('_', ' ', (string) $value));
    }

    /**
     * @return array<string, string> value => label, in form order
     */
    public static function options(): array
    {
        $options = [];
        foreach (self::cases() as $case) {
            $options[$case->value] = $case->label();
        }

        return $options;
    }
}
