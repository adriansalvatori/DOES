<?php

namespace App\Domain\Delivery\Support;

use App\Domain\Delivery\Enums\FulfillmentMethod;
use App\Enums\InstallationKind;
use App\Models\InstallationType;

/**
 * Keeps a work order's installation tags and its fulfillment method in step. "How it gets there" tags (kind
 * fulfillment, set in Settings > Installation) each stand for one fulfillment method, and a work order has at most
 * one of them.
 */
final class FulfillmentTags
{
    /**
     * Upper-case tag name => the method it stands for, for every "how it gets there" type (active or not).
     *
     * @return array<string, FulfillmentMethod>
     */
    public function map(): array
    {
        return InstallationType::query()
            ->where('kind', InstallationKind::FULFILLMENT->value)
            ->whereNotNull('fulfillment_method')
            ->orderBy('sort_order')
            ->get()
            ->mapWithKeys(fn (InstallationType $type): array => [mb_strtoupper(trim((string) $type->name)) => $type->fulfillment_method])
            ->all();
    }

    /**
     * Keeps one "how it gets there" tag: the one just added, else the last one listed.
     *
     * @param  list<string>  $tags
     * @param  list<string>  $previous
     * @return list<string>
     */
    public function keepOne(array $tags, array $previous): array
    {
        $map = $this->map();
        $fulfillment = array_values(array_filter($tags, fn (string $tag): bool => isset($map[mb_strtoupper(trim($tag))])));

        if (count($fulfillment) <= 1) {
            return $tags;
        }

        $added = array_values(array_diff($fulfillment, $previous));
        $keep = $added !== [] ? end($added) : end($fulfillment);

        return array_values(array_filter($tags, fn (string $tag): bool => ! in_array($tag, $fulfillment, true) || $tag === $keep));
    }

    /**
     * @param  list<string>|null  $tags
     */
    public function methodFor(?array $tags): ?FulfillmentMethod
    {
        $map = $this->map();

        foreach ($tags ?? [] as $tag) {
            if (isset($map[mb_strtoupper(trim($tag))])) {
                return $map[mb_strtoupper(trim($tag))];
            }
        }

        return null;
    }

    /**
     * The tags with the "how it gets there" tag swapped for the one that stands for this method (none if no type does).
     *
     * @param  list<string>|null  $tags
     * @return list<string>|null
     */
    public function withMethod(?array $tags, ?FulfillmentMethod $method): ?array
    {
        $map = $this->map();
        $kept = array_values(array_filter($tags ?? [], fn (string $tag): bool => ! isset($map[mb_strtoupper(trim($tag))])));
        $tag = $method !== null ? array_search($method, $map, true) : false;

        if ($tag !== false) {
            $type = InstallationType::query()->whereRaw('UPPER(name) = ?', [$tag])->value('name');
            array_unshift($kept, (string) ($type ?? $tag));
        }

        return $kept === [] ? null : $kept;
    }
}
