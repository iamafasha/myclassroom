<?php

namespace App\Http\Controllers;

use App\Models\Classroom;
use App\Models\Payment;
use App\Payments\PaymentGatewayManager;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Throwable;

class PaymentController extends Controller
{
    /** Starts a payment for a paid class and sends the payer to the gateway's checkout page. */
    public function checkout(Request $request, Classroom $classroom, PaymentGatewayManager $gateways)
    {
        $user = $request->user();

        abort_unless($classroom->isPaid(), 404, 'This class is free.');
        abort_unless($classroom->is_public || $classroom->hasMember($user), 403, 'This class is not open to join.');

        $back = $this->backTo($request);

        if ($classroom->hasUnlocked($user)) {
            return redirect($back)->with('payment_status', 'You already have full access to ' . $classroom->title . '.');
        }

        $payment = Payment::startFor($classroom, $user);
        session(['payment_return.' . $payment->reference => $back]);

        try {
            $url = $gateways->gateway($payment->gateway)->createCheckout($payment, route('payments.return', $payment->reference));
        } catch (Throwable $e) {
            report($e);
            $payment->update(['status' => Payment::FAILED]);

            return redirect($back)->with('payment_error', 'We could not start the payment. Please try again in a moment.');
        }

        return redirect()->away($url);
    }

    /**
     * Where the gateway sends the payer back. Whatever the query string says, access is
     * only granted on what the gateway confirms server to server.
     */
    public function return(Request $request, string $reference)
    {
        $payment = Payment::where('reference', $reference)
            ->where('user_id', $request->user()->id)
            ->firstOrFail();

        $back = session()->pull('payment_return.' . $reference)
            ?? route('dashboard');

        try {
            $payment->confirm();
        } catch (Throwable $e) {
            report($e);
        }

        $title = $payment->classroom?->title ?? 'the class';

        return match (true) {
            $payment->isSuccessful() => redirect($back)->with('payment_status', 'Payment received. You now have full access to ' . $title . '.'),
            $payment->isFailed() => redirect($back)->with('payment_error', 'The payment did not go through. You have not been charged for ' . $title . '.'),
            default => redirect($back)->with('payment_status', 'Your payment is being processed. Lessons unlock as soon as it is confirmed.'),
        };
    }

    /** Server-to-server notice from a gateway that a payment changed. */
    public function webhook(Request $request, string $gateway, PaymentGatewayManager $gateways)
    {
        abort_unless(array_key_exists($gateway, config('payments.gateways', [])), 404);

        $reference = $gateways->gateway($gateway)->referenceFromWebhook($request);

        if (! $reference) {
            return response()->json(['message' => 'Ignored.'], 401);
        }

        $payment = Payment::where('reference', $reference)->where('gateway', $gateway)->first();

        if ($payment) {
            try {
                $payment->confirm();
            } catch (Throwable $e) {
                // A non-2xx makes the gateway retry later.
                report($e);

                return response()->json(['message' => 'Try again.'], 500);
            }
        } else {
            Log::info('Payment webhook for an unknown reference.', compact('gateway', 'reference'));
        }

        return response()->json(['message' => 'OK']);
    }

    /** Only same-site paths, so the redirect can't be pointed elsewhere. */
    private function backTo(Request $request): string
    {
        $back = (string) $request->input('back');

        return str_starts_with($back, '/') && ! str_starts_with($back, '//') ? url($back) : route('dashboard');
    }
}
