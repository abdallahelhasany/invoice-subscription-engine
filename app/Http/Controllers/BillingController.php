<?php

namespace App\Http\Controllers;

use App\Models\Plan;
use Illuminate\Http\Request;
use Illuminate\View\View;

class BillingController extends Controller
{
    public function plans(Request $request): View
    {
        return view('plans.index', [
            'plans' => Plan::where('is_active', true)->orderBy('price_cents')->get()->groupBy(fn ($p) => $p->interval->value),
            'current' => $request->user()->currentSubscription(),
            'trialAvailable' => ! $request->user()->subscriptions()->whereNotNull('trial_ends_at')->exists(),
        ]);
    }

    public function index(Request $request): View
    {
        $user = $request->user();
        $subscription = $user->currentSubscription() ?? $user->subscriptions()->latest('id')->first();

        return view('billing.index', [
            'subscription' => $subscription?->load('plan'),
            'plans' => Plan::where('is_active', true)->orderBy('price_cents')->get(),
            'invoices' => $user->invoices()->latest('issued_at')->latest('id')->paginate(10),
        ]);
    }
}
