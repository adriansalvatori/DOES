<?php

namespace App\Application\Leads\Queries;

use App\Domain\Leads\Models\Lead;
use App\Models\Client;
use App\Models\ClientLocation;
use App\Models\Contact;
use Illuminate\Database\Eloquent\Builder;

/**
 * People and companies we already know with the lead's phone or email. A suggestion: a person decides.
 */
class LeadMatches
{
    /**
     * @return list<array{client: ?Client, contact: ?Contact}>
     */
    public function __invoke(Lead $lead): array
    {
        $phone = (string) $lead->phone_digits;
        $email = (string) $lead->email;

        if ($phone === '' && $email === '') {
            return [];
        }

        $reachedAt = fn (Builder $query): Builder => $query->where(fn (Builder $either) => $either
            ->when($phone !== '', fn (Builder $q) => $q->orWhere('phone', ClientLocation::formatPhoneNumber($phone)))
            ->when($email !== '', fn (Builder $q) => $q->orWhereRaw('lower(email) = ?', [$email])));

        $matches = [];
        $seen = [];

        foreach ($reachedAt(Contact::query())->with('clients')->limit(5)->get() as $contact) {
            $clients = $contact->clients->isEmpty() ? [null] : $contact->clients->take(3)->all();
            foreach ($clients as $client) {
                $matches[] = ['client' => $client, 'contact' => $contact];
                $seen[] = $client?->getKey();
            }
        }

        $locations = $reachedAt(ClientLocation::query())->limit(5)->pluck('client_id');
        $listed = $phone === '' ? collect() : Client::query()->whereNotNull('phones')->get(['id', 'phones'])
            ->filter(fn (Client $client): bool => collect((array) $client->phones)->flatten()->contains(fn ($value): bool => is_scalar($value) && Lead::digits((string) $value) === $phone))
            ->pluck('id');

        foreach (Client::query()->whereIn('id', $locations->merge($listed)->unique()->diff($seen))->limit(5)->get() as $client) {
            $matches[] = ['client' => $client, 'contact' => null];
        }

        return array_slice($matches, 0, 5);
    }
}
