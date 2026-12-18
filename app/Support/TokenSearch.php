<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Splits search input into deduplicated, wildcard-escaped tokens so multi-word queries match across fields.
 */
final class TokenSearch
{
    /**
     * @return list<string>
     */
    public static function tokens(?string $term, int $maxTokens = 6): array
    {
        $trimmed = trim((string) $term);

        if ($trimmed === '') {
            return [];
        }

        $parts = preg_split('/\s+/u', $trimmed, -1, PREG_SPLIT_NO_EMPTY);
        if ($parts === false || $parts === []) {
            return [];
        }

        return array_slice(array_values(array_unique($parts)), 0, $maxTokens);
    }

    public static function like(string $token): string
    {
        return '%'.addcslashes($token, '%_\\').'%';
    }

    /**
     * Applies an AND-of-tokens constraint where each token must satisfy $applyToken($query, $like).
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @param  callable(Builder<TModel>, string): void  $applyToken
     * @return Builder<TModel>
     */
    public static function apply(Builder $query, ?string $term, callable $applyToken, int $maxTokens = 6): Builder
    {
        $tokens = self::tokens($term, $maxTokens);

        if ($tokens === []) {
            return $query;
        }

        return $query->where(function (Builder $outer) use ($tokens, $applyToken): void {
            foreach ($tokens as $token) {
                $like = self::like($token);
                $outer->where(fn (Builder $inner) => $applyToken($inner, $like));
            }
        });
    }
}
