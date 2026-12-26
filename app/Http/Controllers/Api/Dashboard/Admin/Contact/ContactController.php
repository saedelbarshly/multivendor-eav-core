<?php

namespace App\Http\Controllers\Api\Dashboard\Admin\Contact;

use App\Models\Contact;
use App\Enums\PriorityType;
use Illuminate\Http\Request;
use App\Filter\ContactFilter;
use App\Http\Controllers\Controller;
use App\Notifications\GeneralNotification;
use App\Services\General\NotificationMessages;
use App\Http\Resources\Api\General\ContactResource;
use App\Http\Resources\Api\General\SimpleContactResource;
use App\Http\Requests\Api\General\Contact\ContactReplyRequest;

class ContactController extends Controller
{
    public function index(ContactFilter $filter)
    {
        $contacts = Contact::withTrashed()
            ->filter($filter)
            ->latest()->paginate(15);
        SimpleContactResource::wrap('contacts');
        return json(SimpleContactResource::collection($contacts)->response()->getData(true), trans('Retrieved successfully'), 'success', 200);
    }

    public function show($id)
    {
        $contacts = Contact::withTrashed()->with('replies')->findOrFail($id);
        // $contacts->update(['read_at' => now()]);
        return json(ContactResource::make($contacts), trans('Retrieved successfully'), 'success', 200);
    }

    public function reply(ContactReplyRequest $request)
    {
        $contact = Contact::withTrashed()->findOrFail($request->contact_id);
        try {
            $reply = $contact->replies()->create($request->safe()->only('reply') + ['user_id' => auth('api')->id()]);
            $contact->forceFill(['read_at' => now()])->saveQuietly();
            notifySafely($contact->user, new GeneralNotification(NotificationMessages::reply($reply)));
            return json(null, trans('Sent successfully'), 'success', 200);
        } catch (\Exception $e) {
            log_activity('error', [
                'message' => 'Admin contact reply failed',
                'error' => $e->getMessage(),
            ]);
            return json(null, trans('Please try again later'), 'fail', 422);
        }
    }

    public function updateStatus(Request $request, Contact $contact)
    {
        $contact->update(['status' => $request->status]);
        return json(null, trans('Status updated successfully'), 'success', 200);
    }

    public function updatePriority(Request $request, Contact $contact)
    {
        $request->validate([
            'priority' => ['required', 'in:' . implode(',', PriorityType::values())]
        ]);

        $contact->update(['priority' => $request->priority]);
        return json(null, trans('Priority updated successfully'), 'success', 200);
    }

    public function destroy(Contact $contact)
    {
        $contact->delete();
        return json(null, trans('Deleted successfully'), 'success', 200);
    }

    public function forceDelete($id)
    {
        $contact = Contact::withTrashed()->findOrFail($id);
        $contact->forceDelete();
        return json(null, trans('Deleted permanently successfully'), 'success', 200);
    }
}
