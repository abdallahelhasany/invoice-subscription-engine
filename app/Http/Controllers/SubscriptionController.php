<?php

namespace App\Http\Controllers;

use App\Actions\Billing\CancelSubscription;
use App\Actions\Billing\ChangePlan;
use App\Actions\Billing\SubscribeToPlan;
use App\Enums\SubscriptionStatus;
use App\Exceptions\BillingException;
use App\Http\Requests\CancelSubscriptionRequest;
use App\Http\Requests\ChangePlanRequest;
use App\Http\Requests\SubscribeRequest;
use App\Http\Requests\UpdatePaymentMethodRequest;
use App\Models\Plan;
use App\Models\Subscription;
use App\Services\Billing\DunningService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class SubscriptionController extends Controller
{
    public function show(Subscription $subscription): View
    {
        $this->authorize('view', $subscription);

        return view('subscriptions.show', [
            'subscription' => $subscription->load('plan', 'user'),
            'invoices' => $subscription->invoices()->latest('issued_at')->latest('id')->get(),
            'events' => $subscription->events()->latest('occurred_at')->latest('id')->limit(40)->get(),
            'plans' => Plan::where('is_active', true)->orderBy('price_cents')->get(),
        ]);
    }

    public function store(SubscribeRequest $request, SubscribeToPlan $subscribe): RedirectResponse
    {
        try {
            $subscription = $subscribe->handle($request->user(), Plan::findOrFail($request->integer('plan_id')), $request->string('payment_token')->toString());
        } catch (BillingException $e) {
            return back()->withErrors(['plan_id' => $e->getMessage()]);
        }

        $message = match ($subscription->status) {
            SubscriptionStatus::Trialing => 'Your trial has started. Nothing is charged until '.$subscription->trial_ends_at->format('M j, Y').'.',
            SubscriptionStatus::PastDue => 'You are subscribed, but the first payment failed. Update your payment method to keep access.',
            default => 'You are subscribed.',
        };

        return redirect()->route('billing')->with('status', $message);
    }

    public function changePlan(ChangePlanRequest $request, Subscription $subscription, ChangePlan $change): RedirectResponse
    {
        try {
            $invoice = $change->handle($subscription, Plan::findOrFail($request->integer('plan_id')));
        } catch (BillingException $e) {
            return back()->withErrors(['plan_id' => $e->getMessage()]);
        }

        return redirect()->route('billing')->with('status', $invoice
            ? 'Plan changed. Invoice '.$invoice->number.' covers the difference.'
            : 'Plan changed.');
    }

    public function cancel(CancelSubscriptionRequest $request, Subscription $subscription, CancelSubscription $cancel): RedirectResponse
    {
        try {
            $updated = $cancel->handle($subscription, $request->string('mode')->toString());
        } catch (BillingException $e) {
            return back()->withErrors(['mode' => $e->getMessage()]);
        }

        return redirect()->route('billing')->with('status', $updated->status === SubscriptionStatus::Canceled
            ? 'Your subscription was canceled and billing has stopped.'
            : 'Your subscription will end on '.$updated->current_period_end->format('M j, Y').'. You keep access until then.');
    }

    public function resume(Subscription $subscription, CancelSubscription $cancel): RedirectResponse
    {
        $this->authorize('manage', $subscription);

        try {
            $cancel->resume($subscription);
        } catch (BillingException $e) {
            return back()->withErrors(['mode' => $e->getMessage()]);
        }

        return redirect()->route('billing')->with('status', 'Cancellation withdrawn. Your subscription will renew as usual.');
    }

    public function updatePaymentMethod(UpdatePaymentMethodRequest $request, Subscription $subscription): RedirectResponse
    {
        if ($subscription->isTerminal()) {
            return back()->withErrors(['payment_token' => 'This subscription has ended.']);
        }

        $subscription->update(['payment_token' => $request->string('payment_token')->toString()]);

        return redirect()->route('billing')->with('status', 'Payment method updated.');
    }

    public function retryPayment(Subscription $subscription, DunningService $dunning): RedirectResponse
    {
        $this->authorize('manage', $subscription);

        if ($subscription->status !== SubscriptionStatus::PastDue) {
            return back()->withErrors(['payment' => 'There is no unpaid invoice to retry.']);
        }

        return $dunning->retryNow($subscription) === 'recovered'
            ? redirect()->route('billing')->with('status', 'Payment received. Your subscription is active again.')
            : back()->withErrors(['payment' => 'The payment failed again. Check the payment method and retry.']);
    }
}
