<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * الرابط الذكي لتحميل تطبيقات البوابة: آيفون ← App Store، وغيره ← Google Play.
 *
 * المصدر الواحد للروابط `config('feedback.apps')`. القرار على السيرفر بنوع الجهاز فيعمل بلا JavaScript.
 * ⚠️ المفتاح من قائمة الإعداد وحدها، والرابط يجب أن يكون http(s) — لا نحوّل إلى مخطط غريب (javascript: …).
 */
class FeedbackAppRedirectController extends Controller
{
    public function __invoke(Request $request, string $app): RedirectResponse
    {
        $links = config('feedback.apps.'.$app);
        abort_unless(is_array($links), 404);

        $primary = preg_match('/iPhone|iPad|iPod/i', (string) $request->userAgent()) ? 'ios' : 'android';
        $secondary = $primary === 'ios' ? 'android' : 'ios';

        // الرابط الأنسب لجهازه، وإن لم يُضبط فالآخر (كي لا يموت الزر لتطبيقٍ له متجرٌ واحد)
        foreach ([$primary, $secondary] as $store) {
            $url = trim((string) ($links[$store] ?? ''));
            if ($url !== '' && preg_match('#^https?://#i', $url)) {
                return redirect()->away($url)->header('Vary', 'User-Agent');
            }
        }

        abort(404);
    }
}
