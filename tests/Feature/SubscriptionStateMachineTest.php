<?php

namespace Tests\Feature;

use App\Enums\SubscriptionStatus;
use App\Exceptions\IllegalSubscriptionTransition;
use App\Models\SubscriptionEvent;
use App\Services\Billing\SubscriptionStateMachine;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\InteractsWithBilling;
use Tests\TestCase;

class SubscriptionStateMachineTest extends TestCase
{
    use InteractsWithBilling, RefreshDatabase;

    public static function illegal(): array
    {
        return [
            'canceled cannot come back' => [SubscriptionStatus::Canceled, SubscriptionStatus::Active],
            'expired cannot come back' => [SubscriptionStatus::Expired, SubscriptionStatus::Active],
            'expired cannot be canceled' => [SubscriptionStatus::Expired, SubscriptionStatus::Canceled],
            'active cannot go back to trialing' => [SubscriptionStatus::Active, SubscriptionStatus::Trialing],
            'active cannot expire without being past due' => [SubscriptionStatus::Active, SubscriptionStatus::Expired],
            'trialing cannot expire' => [SubscriptionStatus::Trialing, SubscriptionStatus::Expired],
            'past due cannot return to trialing' => [SubscriptionStatus::PastDue, SubscriptionStatus::Trialing],
        ];
    }

    #[DataProvider('illegal')]
    public function test_illegal_transition_is_refused_and_leaves_no_trace(SubscriptionStatus $from, SubscriptionStatus $to): void
    {
        $subscription = $this->subscribe(null, $this->plan());
        $subscription->forceFill(['status' => $from])->save();
        $events = SubscriptionEvent::count();

        try {
            app(SubscriptionStateMachine::class)->transition($subscription, $to);
            $this->fail('The transition should have been refused.');
        } catch (IllegalSubscriptionTransition $e) {
            $this->assertStringContainsString($from->value, $e->getMessage());
        }

        $this->assertSame($from, $subscription->fresh()->status);
        $this->assertSame($events, SubscriptionEvent::count());
    }

    public function test_every_allowed_transition_is_applied_and_logged(): void
    {
        $allowed = [
            [SubscriptionStatus::Trialing, SubscriptionStatus::Active],
            [SubscriptionStatus::Trialing, SubscriptionStatus::PastDue],
            [SubscriptionStatus::Trialing, SubscriptionStatus::Canceled],
            [SubscriptionStatus::Active, SubscriptionStatus::PastDue],
            [SubscriptionStatus::Active, SubscriptionStatus::Canceled],
            [SubscriptionStatus::PastDue, SubscriptionStatus::Active],
            [SubscriptionStatus::PastDue, SubscriptionStatus::Canceled],
            [SubscriptionStatus::PastDue, SubscriptionStatus::Expired],
        ];

        foreach ($allowed as [$from, $to]) {
            $subscription = $this->subscribe(null, $this->plan());
            $subscription->forceFill(['status' => $from])->save();

            app(SubscriptionStateMachine::class)->transition($subscription, $to, 'test');

            $this->assertSame($to, $subscription->fresh()->status);
            $this->assertDatabaseHas('subscription_events', [
                'subscription_id' => $subscription->id, 'type' => 'status_changed',
                'from_status' => $from->value, 'to_status' => $to->value, 'note' => 'test',
            ]);
        }
    }

    public function test_terminal_states_have_no_exits(): void
    {
        $this->assertTrue(SubscriptionStatus::Canceled->isTerminal());
        $this->assertTrue(SubscriptionStatus::Expired->isTerminal());
        $this->assertFalse(SubscriptionStatus::PastDue->isTerminal());
    }
}
