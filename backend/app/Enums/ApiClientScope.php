<?php

namespace App\Enums;

enum ApiClientScope: string
{
    case CatalogRead = 'catalog:read';
    case OrdersLookup = 'orders:lookup';
    case InventoryRead = 'inventory:read';
    case ReportsRead = 'reports:read';
    case ReviewsRead = 'reviews:read';
    case DraftsWrite = 'drafts:write';
    case NotesWrite = 'notes:write';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    public static function isValid(string $value): bool
    {
        return self::tryFrom($value) !== null;
    }
}
