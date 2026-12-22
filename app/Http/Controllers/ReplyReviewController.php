<?php

namespace App\Http\Controllers;

use App\Exceptions\InvalidTransition;
use App\Models\ReplyDraft;
use App\Services\ReplyReview;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ReplyReviewController extends Controller
{
    public function __construct(private ReplyReview $review) {}

    public function approve(Request $request, ReplyDraft $draft): RedirectResponse
    {
        $data = $request->validate([
            'subject' => ['required', 'string', 'max:200'],
            'body' => ['required', 'string', 'max:5000'],
        ]);

        // Browsers submit textareas with CRLF, which would make every reply look edited.
        $body = str_replace("\r\n", "\n", $data['body']);

        try {
            $this->review->approve($draft, $request->user(), $data['subject'], $body);
        } catch (InvalidTransition $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('leads.index')->with('status', 'Reply approved and queued for sending.');
    }

    public function resolve(Request $request, ReplyDraft $draft): RedirectResponse
    {
        $data = $request->validate(['action' => ['required', 'in:resend,confirm']]);

        try {
            $this->review->resolveDelivery($draft, $request->user(), $data['action'] === 'resend');
        } catch (InvalidTransition $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('status', $data['action'] === 'resend' ? 'Reply queued again.' : 'Marked as delivered.');
    }

    public function reject(Request $request, ReplyDraft $draft): RedirectResponse
    {
        try {
            $this->review->reject($draft, $request->user());
        } catch (InvalidTransition $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('leads.index')->with('status', 'Reply rejected and lead closed.');
    }
}
