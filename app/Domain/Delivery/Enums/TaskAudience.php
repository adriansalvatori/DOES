<?php

namespace App\Domain\Delivery\Enums;

/**
 * Who a task is for, which is what its pill color shows on Plan week (owner exception to "color = health only",
 * 2026-12-12, after the legacy planner's color by destination): the client, the reviewer, production, or plain design
 * work. The palette avoids the health colors (red, amber, green), so a pill never reads as late or done.
 */
enum TaskAudience: string
{
    case CLIENT = 'client';
    case REVIEWER = 'reviewer';
    case PRODUCTION = 'production';
    case DESIGN = 'design';

    public function label(): string
    {
        return match ($this) {
            self::CLIENT => __('For the client'),
            self::REVIEWER => __('For the reviewer'),
            self::PRODUCTION => __('For production'),
            self::DESIGN => __('Design work'),
        };
    }

    /**
     * Where a gate leads tells who it is for.
     */
    public static function forStatus(?DeliverableStatus $status): ?self
    {
        return match ($status) {
            DeliverableStatus::INTERNAL_REVIEW => self::REVIEWER,
            DeliverableStatus::CLIENT_REVIEW => self::CLIENT,
            DeliverableStatus::PRODUCTION_FILES, DeliverableStatus::READY_FOR_PRODUCTION, DeliverableStatus::PRODUCTION_QUEUE => self::PRODUCTION,
            default => null,
        };
    }

    /**
     * The legacy subtask category (what the old planner colored by).
     */
    public static function forLegacyCategory(?string $category): ?self
    {
        return match ($category) {
            'client_adjustments' => self::CLIENT,
            'camila_adjustments' => self::REVIEWER,
            'production_adjustments' => self::PRODUCTION,
            default => null,
        };
    }
}
