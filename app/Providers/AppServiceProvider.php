<?php

namespace App\Providers;

use App\Contracts\PaymentGateway;
use App\Models\User;
use App\Services\Billing\SimulatedPaymentGateway;
use App\Support\Money;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(PaymentGateway::class, SimulatedPaymentGateway::class);
    }

    public function boot(): void
    {
        Gate::define('view-admin', fn (User $user) => $user->isAdmin());

        Blade::directive('money', fn (string $expression) => '<?php echo e(\\'.Money::class."::format((int) ({$expression}))); ?>");
    }
}
