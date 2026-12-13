<?php

namespace App\Http\Controllers;

use App\Support\Notifications\Notifier;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * الضغط على إشعار الموبايل: يعلّم التنبيه مقروءاً في الجرس ثم يفتح رابطه — كالضغط على سطره في الجرس.
 *
 * ⚠️ المعرّف من الرابط: تنبيه غير المستخدم لا يُمسّ ولا يُعطي رابطه (Notifier::open)، فيُردّ إلى «كل التنبيهات».
 */
class OpenNotificationController extends Controller
{
    public function __invoke(Request $request, string $notification): RedirectResponse
    {
        $url = Notifier::open($request->user(), [$notification]);

        return redirect($url ?: route('notifications.index'));
    }
}
