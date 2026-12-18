<?php

use Illuminate\Foundation\Testing\RefreshDatabase;

/**
 * الصفحة الرئيسية للبوابة: عجلة الكروت (الموبايل فقط) وشريط تحميل التطبيقات بالرابط الذكي.
 */
uses(RefreshDatabase::class);

const IOS_UA = 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) AppleWebKit/605.1.15 Mobile/15E148';
const ANDROID_UA = 'Mozilla/5.0 (Linux; Android 14; Pixel 8) AppleWebKit/537.36 Chrome/120 Mobile Safari/537.36';

function appLinks(array $over = []): void
{
    config(['feedback.apps' => $over + [
        'booking' => ['ios' => null, 'android' => null],
        'masr'    => ['ios' => null, 'android' => null],
        'id'      => ['ios' => null, 'android' => null],
    ]]);
}

it('sends an iPhone to the App Store and anything else to Google Play', function () {
    appLinks(['masr' => ['ios' => 'https://apps.apple.com/app/masr', 'android' => 'https://play.google.com/store/apps/details?id=masr']]);

    $this->withHeader('User-Agent', IOS_UA)->get(route('feedback.app', 'masr'))
        ->assertRedirect('https://apps.apple.com/app/masr');
    $this->withHeader('User-Agent', ANDROID_UA)->get(route('feedback.app', 'masr'))
        ->assertRedirect('https://play.google.com/store/apps/details?id=masr');
    // كمبيوتر: Google Play أيضاً
    $this->withHeader('User-Agent', 'Mozilla/5.0 (Windows NT 10.0) Chrome/120')->get(route('feedback.app', 'masr'))
        ->assertRedirect('https://play.google.com/store/apps/details?id=masr');
});

it('falls back to the other store when only one link is set', function () {
    appLinks(['id' => ['ios' => 'https://apps.apple.com/app/id', 'android' => null]]);

    $this->withHeader('User-Agent', ANDROID_UA)->get(route('feedback.app', 'id'))
        ->assertRedirect('https://apps.apple.com/app/id');
});

it('returns 404 for an unknown app, an app with no links, and a non-http link', function () {
    appLinks(['booking' => ['ios' => 'javascript:alert(1)', 'android' => 'ftp://x']]);

    $this->get(route('feedback.app', 'nope'))->assertNotFound();
    $this->get(route('feedback.app', 'masr'))->assertNotFound();
    $this->get(route('feedback.app', 'booking'))->assertNotFound();
});

it('shows the apps strip only for apps that have a link', function () {
    appLinks();
    $this->get(route('feedback'))->assertOk()->assertDontSee('حمّل التطبيقات');

    appLinks(['masr' => ['ios' => 'https://apps.apple.com/app/masr', 'android' => null]]);
    $this->get(route('feedback'))->assertOk()
        ->assertSee('حمّل التطبيقات')
        ->assertSee(route('feedback.app', 'masr'))
        ->assertSee('مصر الرقمية')
        ->assertDontSee('تطبيق الحجز')
        ->assertDontSee('الهوية الرقمية');
});

it('renders the wheel hook only when the wheel switch is on', function () {
    config(['feedback.wheel' => true]);
    $this->get(route('feedback'))->assertOk()->assertSee('data-wheel', false)->assertSee('class="wheel"', false);

    config(['feedback.wheel' => false]);
    $this->get(route('feedback'))->assertOk()->assertDontSee('data-wheel', false)->assertDontSee('class="wheel"', false);
});

it('keeps the grid cards in the page for desktop and no-JS even when the wheel is on', function () {
    config(['feedback.wheel' => true]);
    $this->get(route('feedback'))->assertOk()
        ->assertSee(route('feedback.rating'))
        ->assertSee(route('feedback.satisfaction'))
        ->assertSee('class="groups"', false);
});

it('does not let the app redirect path swallow the message-type route', function () {
    $this->get(route('feedback.message', 'problem'))->assertOk();
});

it('has no «نسعد بخدمتك» eyebrow above the landing title', function () {
    $this->get(route('feedback'))->assertOk()->assertSee('رأيك')->assertDontSee('نسعد بخدمتك');
});
