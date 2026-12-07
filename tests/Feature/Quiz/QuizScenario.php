<?php

namespace Tests\Feature\Quiz;

use App\Actions\Tenants\CreateTenant;
use App\Actions\Tickets\IssueTicket;
use App\Enums\LegalForm;
use App\Enums\TenantPermission;
use App\Models\Event;
use App\Models\PaymentAccount;
use App\Models\Quiz;
use App\Models\Registration;
use App\Models\Tenant;
use App\Models\Ticket;
use App\Models\TicketArrival;
use App\Models\User;

/**
 * Le decor commun des tests du jeu de questions : une organisation publiable, un evenement publie
 * avec son jeu, des billets confirmes et entres.
 */
trait QuizScenario
{
    protected function quizTenant(?User $owner = null, string $subdomain = 'convive-ci'): Tenant
    {
        $owner ??= User::factory()->withTwoFactor()->create();
        $tenant = app(CreateTenant::class)->handle($owner, 'Association Convive');

        $tenant->brandingOrCreate()->fill([
            'display_name' => 'Convive',
            'legal_name' => 'Association Convive',
            'legal_form' => LegalForm::Association,
            'representative_name' => 'Aya Kouassi',
            'city' => 'Abidjan',
            'country' => 'CI',
            'phone' => '+225 07 07 12 34 56',
        ])->save();

        $tenant->update(['subdomain' => $subdomain]);
        $tenant->asCurrent(fn () => PaymentAccount::factory()->create());

        return $tenant->fresh();
    }

    protected function quizEvent(Tenant $tenant): Event
    {
        return $tenant->asCurrent(function () {
            $event = Event::factory()->published()->create();
            $event->paymentAccounts()->sync(PaymentAccount::publiclyVisible()->pluck('id')->all());

            return $event->fresh();
        });
    }

    protected function quizFor(Tenant $tenant, Event $event, bool $requiresArrival = true): Quiz
    {
        return $tenant->asCurrent(fn () => Quiz::factory()->create([
            'event_id' => $event->id,
            'requires_arrival' => $requiresArrival,
        ]));
    }

    /**
     * A ticket of a confirmed registration for one person, scanned at the door unless told not.
     */
    protected function quizTicket(Tenant $tenant, Event $event, bool $arrived = true, string $name = 'Kouame Aya'): Ticket
    {
        return $tenant->asCurrent(function () use ($event, $arrived, $name) {
            $registration = Registration::factory()->confirmed()->create([
                'event_id' => $event->id,
                'party_size' => 1,
                'name' => $name,
            ]);
            $ticket = app(IssueTicket::class)->handle($registration);

            if ($arrived) {
                TicketArrival::create(['ticket_id' => $ticket->id, 'performed_by_user_id' => 1]);
            }

            return $ticket->fresh();
        });
    }

    /**
     * A member of the tenant carrying a profile made of the given permissions only.
     *
     * @param  array<int, TenantPermission>  $permissions
     */
    protected function quizMember(Tenant $tenant, array $permissions): User
    {
        $user = User::factory()->withTwoFactor()->create();
        $this->joinWithPermissions($tenant, $user, $permissions, 'Personnalise '.$user->id);

        return $user;
    }

    protected function publicUrl(Tenant $tenant, string $path): string
    {
        $appUrl = parse_url((string) config('app.url'));
        $port = isset($appUrl['port']) ? ':'.$appUrl['port'] : '';
        $domain = $tenant->subdomain.'.'.config('convive.public_domain');

        return ($appUrl['scheme'] ?? 'http')."://{$domain}{$port}/".ltrim($path, '/');
    }
}
