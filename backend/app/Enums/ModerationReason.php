<?php

namespace App\Enums;

/**
 * Why a moderator rejected a piece of content.
 *
 * The code travels to the customer; the localized label is what the customer
 * sees on their own reviews/questions page. The free-text
 * `moderation_note` a moderator attaches stays internal — the customer
 * gets the category, not the editorial detail.
 */
enum ModerationReason: string
{
    case Spam = 'spam';
    case Offensive = 'offensive';
    case OffTopic = 'off_topic';
    case PersonalInfo = 'personal_info';
    case Fake = 'fake';
    case Other = 'other';

    /**
     * The display label the customer sees.
     */
    public function label(): string
    {
        return match ($this) {
            self::Spam => 'Promotional content or spam',
            self::Offensive => 'Offensive content',
            self::OffTopic => 'Off-topic or unrelated to product',
            self::PersonalInfo => 'Contains personal information',
            self::Fake => 'Fake review or question',
            self::Other => 'Other reasons',
        };
    }

    /**
     * The code the API and the customer work with.
     */
    public function code(): string
    {
        return $this->value;
    }
}
