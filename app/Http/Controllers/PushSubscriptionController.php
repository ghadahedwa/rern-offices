<?php

namespace App\Http\Controllers;

use App\Models\PushSubscription;
use App\Support\FeedbackResults\FeedbackAccess;
use App\Support\Notifications\PushSender;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * تسجيل الجهاز لإشعارات الموبايل وإلغاؤه — يستدعيه المتصفح بعد موافقة المستخدم (pushManager.subscribe).
 *
 * ⚠️ العنوان (endpoint) من المتصفح والسيرفر يرسل إليه لاحقاً: يُقبل **https لخدمات الإشعارات المعروفة وحدها**
 *    (`webpush.allowed_hosts`)، وإلا صار السيرفر يطلب أي رابطٍ يُدسّ له.
 * ⚠️ الجهاز لمستخدمٍ واحد: دخول آخر على الجهاز نفسه يأخذ الاشتراك، والخروج يحذفه (`forgetSessionDevice`).
 */
class PushSubscriptionController extends Controller
{
    public const SESSION_KEY = 'push.endpoint_hash';

    public function store(Request $request): JsonResponse
    {
        abort_unless(PushSender::enabled(), 404);
        abort_unless(FeedbackAccess::canReceiveNotifications($request->user()), 403);

        $data = $request->validate([
            'endpoint'        => ['required', 'string', 'max:2000'],
            'keys.p256dh'     => ['required', 'string', 'max:255'],
            'keys.auth'       => ['required', 'string', 'max:255'],
            'contentEncoding' => ['nullable', 'in:aes128gcm,aesgcm'],
        ]);

        abort_unless(self::allowedEndpoint($data['endpoint']), 422);

        $hash = PushSubscription::hashOf($data['endpoint']);

        PushSubscription::updateOrCreate(['endpoint_hash' => $hash], [
            'user_id'          => $request->user()->id,
            'endpoint'         => $data['endpoint'],
            'public_key'       => $data['keys']['p256dh'],
            'auth_token'       => $data['keys']['auth'],
            'content_encoding' => $data['contentEncoding'] ?? 'aes128gcm',
            'user_agent'       => Str::limit((string) $request->userAgent(), 250, ''),
        ]);

        $request->session()->put(self::SESSION_KEY, $hash);

        return response()->json(['ok' => true]);
    }

    public function destroy(Request $request): JsonResponse
    {
        $endpoint = (string) $request->input('endpoint', '');

        // اشتراك المستخدم نفسه وحده — عنوانٌ لغيره لا يُمسّ
        PushSubscription::where('user_id', $request->user()->id)
            ->where('endpoint_hash', PushSubscription::hashOf($endpoint))->delete();

        $request->session()->forget(self::SESSION_KEY);

        return response()->json(['ok' => true]);
    }

    public static function allowedEndpoint(string $endpoint): bool
    {
        $parts = parse_url($endpoint);

        if (($parts['scheme'] ?? '') !== 'https' || empty($parts['host']) || isset($parts['user']) || isset($parts['port'])) {
            return false;
        }

        $host = strtolower($parts['host']);

        foreach ((array) config('webpush.allowed_hosts', []) as $allowed) {
            if ($host === $allowed || str_ends_with($host, '.'.$allowed)) {
                return true;
            }
        }

        return false;
    }

    /** عند الخروج: جهاز هذه الجلسة لا يرنّ لصاحبه بعد أن تركه (جهاز مشترك). */
    public static function forgetSessionDevice(?int $userId): void
    {
        $hash = session(self::SESSION_KEY);

        if ($userId && is_string($hash) && $hash !== '') {
            PushSubscription::where('user_id', $userId)->where('endpoint_hash', $hash)->delete();
        }
    }
}
