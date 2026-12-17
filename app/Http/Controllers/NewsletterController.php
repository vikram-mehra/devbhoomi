<?php

namespace App\Http\Controllers;

use App\Models\NewsletterSubscriber;
use App\Models\Setting;
use Illuminate\Http\Request;

class NewsletterController extends Controller
{
    /**
     * Footer and popup newsletter sign-up (QA FUI-007).
     * Both forms post here with method="post"; JavaScript sends the same request
     * with Accept: application/json, and the plain form post still works without JS.
     */
    public function subscribe(Request $request)
    {
        $data = $request->validate([
            'email' => ['required', 'email:rfc', 'max:191'],
            'source' => ['nullable', 'in:footer,popup'],
        ]);

        $email = strtolower(trim($data['email']));

        $subscriber = NewsletterSubscriber::firstOrNew(['email' => $email]);
        $subscriber->source = $subscriber->source ?: ($data['source'] ?? null);
        $subscriber->user_id = $subscriber->user_id ?: optional($request->user())->id;
        $subscriber->unsubscribed_at = null;
        $subscriber->save();

        $code = (string) Setting::getValue('newsletter_coupon_code', 'WELCOME10');
        $message = $code !== ''
            ? __('Thanks — you are subscribed. Use code :code for 10% off your first order.', ['code' => $code])
            : __('Thanks — you are subscribed.');

        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'message' => $message, 'code' => $code]);
        }

        return back()->with('status', $message);
    }
}
