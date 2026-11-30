<?php

namespace App\Enums;

enum ReturnReason: string
{
    // Seller fault set
    case Defective = 'defective';
    case WrongItem = 'wrong_item';
    case DamagedInTransit = 'damaged_in_transit';
    case NotAsDescribed = 'not_as_described';

    // Customer choice set
    case ChangedMind = 'changed_mind';
    case SizeIssue = 'size_issue';
    case Other = 'other';

    public function isSellerFault(): bool
    {
        return match ($this) {
            self::Defective, self::WrongItem, self::DamagedInTransit, self::NotAsDescribed => true,
            self::ChangedMind, self::SizeIssue, self::Other => false,
        };
    }

    public function requiresEvidence(): bool
    {
        return $this->isSellerFault();
    }

    /**
     * @return list<ReturnCondition>
     */
    public function allowedConditions(): array
    {
        if ($this->isSellerFault()) {
            return [
                ReturnCondition::Unopened,
                ReturnCondition::OpenedUnused,
                ReturnCondition::Used,
                ReturnCondition::Damaged,
            ];
        }

        // Customer choice only allows unopened or opened-unused
        return [
            ReturnCondition::Unopened,
            ReturnCondition::OpenedUnused,
        ];
    }

    public function label(): string
    {
        return match ($this) {
            self::Defective => 'Item is defective or has a technical fault',
            self::WrongItem => 'Wrong item received (does not match order)',
            self::DamagedInTransit => 'Item was damaged in transit',
            self::NotAsDescribed => 'Item does not match the product description',
            self::ChangedMind => 'Changed mind / No longer needed',
            self::SizeIssue => 'Size or fit issue',
            self::Other => 'Other reason',
        };
    }
}
