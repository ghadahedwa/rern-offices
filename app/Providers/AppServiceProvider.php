<?php

namespace App\Providers;

use Carbon\CarbonImmutable;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // singleton: الظرف وبنود المنيو يقرأون نفس الأرقام في الطلب الواحد،
        // فالحفظ داخل الكائن يمنع استعلامين لرقم واحد.
        $this->app->singleton(\App\Support\CorrespondenceCounters::class);

        // إشعارات الموبايل — القناة الحقيقية؛ الاختبارات تستبدلها فلا تطلب خدمةً خارجية
        $this->app->bind(\App\Support\Notifications\Push\PushGateway::class, \App\Support\Notifications\Push\WebPushGateway::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();

        // super-admin يتجاوز جميع الصلاحيات (bypass مركزي بدل الفحص اليدوي المتكرر)
        Gate::before(fn ($user, string $ability) => $user->hasRole('super-admin') ? true : null);

        Event::listen(Login::class, function (Login $event) {
            DB::table('sessions')
                ->where('user_id', $event->user->getAuthIdentifier())
                ->where('id', '!=', session()->getId())
                ->delete();

            activity()
                ->causedBy($event->user)
                ->event('login')
                ->withProperties(['ip' => request()->ip()])
                ->log('تسجيل دخول');
        });

        Event::listen(Logout::class, function (Logout $event) {
            // جهاز هذه الجلسة لا يرنّ لصاحبه بعد خروجه (جهاز مشترك)
            \App\Http\Controllers\PushSubscriptionController::forgetSessionDevice($event->user?->getAuthIdentifier());

            if ($event->user) {
                activity()
                    ->causedBy($event->user)
                    ->event('logout')
                    ->withProperties(['ip' => request()->ip()])
                    ->log('تسجيل خروج');
            }
        });
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : Password::min(4),
        );
    }
}
