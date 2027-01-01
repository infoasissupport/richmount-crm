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
    case AssetPurchaseVehicle = 'asset_purchase_vehicle';
    case Transportation = 'transport';
    case Travelling = 'travelling';
    case Fuel = 'fuel';
    case FoodRefreshment = 'meals';
    case Parking = 'parking';
    case PermitFee = 'permits';
    case Wages = 'wages';
    case Housekeeping = 'housekeeping';
    case DigitalIt = 'digital_it';
    case Other = 'other';

    /**
     * Keys from previous category lists, kept for reading historical rows.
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
            self::Purchase => 'Purchase (Materials / Tools / Site Fuel / Rental)',
            self::AssetPurchase => 'Asset Purchase (FA & Equipments)',
            self::AssetPurchaseVehicle => 'Asset Purchase (Vehicle)',
            self::Transportation => 'Delivery & Transportation Expense',
            self::Travelling => 'Travelling Expense',
            self::Fuel => 'Vehicle Fuel Expense',
            self::FoodRefreshment => 'Food & Refreshment Expense',
            self::Parking => 'Vehicle Parking Expense',
            self::PermitFee => 'Permit & Gate Pass Expense',
            self::Wages => 'Wages (Outside Labour)',
            self::Housekeeping => 'Housekeeping Expense',
            self::DigitalIt => 'Digital & IT Service Expense',
            self::Other => 'Other Miscellaneous Expense',
        };
    }

    /**
     * Vehicle Fuel and Vehicle Parking expenses always require a vehicle.
     */
    public function requiresVehicle(): bool
    {
        return $this === self::Fuel || $this === self::Parking;
    }

    /**
     * Wages (Outside Labour) and Travelling Expense require a party name.
     */
    public function requiresPartyName(): bool
    {
        return $this === self::Wages || $this === self::Travelling;
    }

    /**
     * Travelling Expense requires a travel mode (Air / Metro / Taxi / Others).
     */
    public function requiresTravelMode(): bool
    {
        return $this === self::Travelling;
    }

    /**
     * These three categories sync to Zoho Books Bills instead of Zoho Expenses:
     * Purchase (Materials / Tools / Site Fuel / Rental), Asset Purchase (FA & Equipments), Asset Purchase (Vehicle).
     */
    public function syncsAsZohoBill(): bool
    {
        return match ($this) {
            self::Purchase, self::AssetPurchase, self::AssetPurchaseVehicle => true,
            default => false,
        };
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
