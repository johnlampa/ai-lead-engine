<?php

namespace App\Enums;

enum LeadStatus: string
{
    case Received = 'received';
    case AwaitingApproval = 'awaiting_approval';
    case NeedsReview = 'needs_review';
    case Approved = 'approved';
    case DeliveryIssue = 'delivery_issue';
    case Replied = 'replied';
    case Closed = 'closed';
    case Duplicate = 'duplicate';
    case Failed = 'failed';

    public function label(): string
    {
        return ucfirst(str_replace('_', ' ', $this->value));
    }

    /** @return list<self> */
    public static function actionable(): array
    {
        return [self::AwaitingApproval, self::NeedsReview, self::DeliveryIssue, self::Failed];
    }
}
