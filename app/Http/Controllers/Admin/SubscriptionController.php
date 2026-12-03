<?php

namespace App\Http\Controllers\Admin;

use App\Enums\SubscriptionStatus;
use App\Http\Controllers\Controller;
use App\Models\Subscription;
use App\Services\Billing\MrrCalculator;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SubscriptionController extends Controller
{
    public function index(Request $request, MrrCalculator $mrr): View
    {
        $status = SubscriptionStatus::tryFrom((string) $request->query('status'));

        $subscriptions = Subscription::query()
            ->with('user', 'plan')
            ->when($status, fn ($q) => $q->where('status', $status->value))
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();

        return view('admin.subscriptions.index', [
            'subscriptions' => $subscriptions,
            'mrr' => $mrr->calculate(),
            'counts' => Subscription::query()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status'),
            'filter' => $status,
        ]);
    }
}
