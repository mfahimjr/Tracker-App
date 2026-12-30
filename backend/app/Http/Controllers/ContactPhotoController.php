<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreContactPhotoRequest;
use App\Http\Resources\ContactResource;
use App\Models\Contact;
use App\Support\ImageStore;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

// tracker-2-phase2-extras, requirement 7. Photos live on the private disk and are streamed by the API.
class ContactPhotoController extends Controller
{
    public function store(StoreContactPhotoRequest $request, Contact $contact, ImageStore $images): ContactResource
    {
        $this->authorize('managePhoto', $contact);

        // The new file is written first, so a failed decode leaves the old photo in place (design, error handling).
        $path = $images->store($request->file('photo'), 'contact-photos');
        $previous = $contact->photo_path;
        $contact->forceFill(['photo_path' => $path])->save();
        $images->delete($previous);

        return new ContactResource($contact->refresh()->load(['manager', 'projects:id,name']));
    }

    public function show(Contact $contact): StreamedResponse
    {
        $this->authorize('view', $contact);
        $disk = Storage::disk('local');
        abort_if(! $contact->photo_path || ! $disk->exists($contact->photo_path), Response::HTTP_NOT_FOUND);

        return $disk->response($contact->photo_path, null, [
            'Cache-Control' => 'private, max-age=86400',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function destroy(Contact $contact, ImageStore $images): ContactResource
    {
        $this->authorize('managePhoto', $contact);
        $previous = $contact->photo_path;
        $contact->forceFill(['photo_path' => null])->save();
        $images->delete($previous);

        return new ContactResource($contact->refresh()->load(['manager', 'projects:id,name']));
    }
}
