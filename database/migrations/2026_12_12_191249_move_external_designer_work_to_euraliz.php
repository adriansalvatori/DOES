<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * The owner retired "Diseñador Externo" (2026-12-12): every deliverable, task and follow-up of his goes to Euraliz,
     * and he is deleted, both as a user and as the legacy designer the backfill would otherwise create him from.
     * Each moved deliverable gets an "assignee_changed" event so its history says why. Does nothing if either
     * person is missing.
     */
    public function up(): void
    {
        $external = DB::table('designers')->where('slug', 'disenador-externo')->first();
        $euraliz = DB::table('designers')->where('slug', 'euraliz')->first();

        if ($external === null || $euraliz === null) {
            return;
        }

        $fromUser = $external->user_id !== null ? DB::table('users')->where('id', $external->user_id)->first() : null;
        $toUser = $euraliz->user_id !== null ? DB::table('users')->where('id', $euraliz->user_id)->first() : null;

        DB::transaction(function () use ($external, $euraliz, $fromUser, $toUser): void {
            if ($fromUser !== null && $toUser !== null) {
                $now = now();
                $moved = DB::table('orders')->where('assignee_id', $fromUser->id)->pluck('id');

                DB::table('order_events')->insert($moved->map(fn (int $orderId): array => [
                    'order_id' => $orderId,
                    'event_type' => 'assignee_changed',
                    'actor' => 'system',
                    'previous_value' => $fromUser->name,
                    'new_value' => $toUser->name,
                    'metadata' => json_encode(['from_id' => $fromUser->id, 'to_id' => $toUser->id, 'actor_id' => null, 'actor_kind' => 'system', 'reason' => 'external_designer_retired']),
                    'created_at' => $now,
                    'updated_at' => $now,
                ])->all());

                DB::table('orders')->where('assignee_id', $fromUser->id)->update(['assignee_id' => $toUser->id]);
                DB::table('related_tasks')->where('assignee_user_id', $fromUser->id)->update(['assignee_user_id' => $toUser->id]);
                DB::table('alerts')->where('user_id', $fromUser->id)->update(['user_id' => $toUser->id]);
                DB::table('blocks')->where('owner_id', $fromUser->id)->update(['owner_id' => $toUser->id]);
            }

            // Legacy columns the old screens and the backfill read.
            DB::table('designer_order')->where('designer_id', $external->id)
                ->whereIn('order_id', DB::table('designer_order')->where('designer_id', $euraliz->id)->select('order_id'))
                ->delete();
            DB::table('designer_order')->where('designer_id', $external->id)->update(['designer_id' => $euraliz->id]);
            DB::table('orders')->where('designer_id', $external->id)->update(['designer_id' => $euraliz->id]);
            DB::table('related_tasks')->where('assignee_id', $external->id)->update(['assignee_id' => $euraliz->id]);

            DB::table('designers')->where('id', $external->id)->delete();

            if ($fromUser !== null) {
                DB::table('users')->where('id', $fromUser->id)->delete();
            }
        });
    }

    /**
     * A deleted person and their reassigned work cannot be told apart from Euraliz's own: nothing to restore.
     */
    public function down(): void {}
};
