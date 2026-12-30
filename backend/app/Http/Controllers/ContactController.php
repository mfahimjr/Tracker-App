<?php

namespace App\Http\Controllers;

use App\Enums\ContactGroup;
use App\Http\Requests\StoreContactRequest;
use App\Http\Resources\ContactResource;
use App\Models\Contact;
use App\Support\Csv;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

// Master prompt section 11: Staff, Partner and Client groups with search, filters, archive and export.
class ContactController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', Contact::class);

        return ContactResource::collection(
            $this->filtered($request)->with(['manager', 'projects:id,name'])
                ->orderBy('name')->orderBy('id')
                ->paginate((int) $request->input('per_page', 50))->withQueryString()
        );
    }

    public function show(Contact $contact): ContactResource
    {
        $this->authorize('view', $contact);

        return new ContactResource($contact->load(['manager', 'projects:id,name']));
    }

    public function store(StoreContactRequest $request): JsonResponse
    {
        $this->authorize('create', Contact::class);

        $contact = DB::transaction(function () use ($request) {
            $contact = Contact::create($this->attributes($request->validated()) + ['created_by' => $request->user()->id]);
            $contact->projects()->sync($request->validated('project_ids', []));

            return $contact;
        });

        return (new ContactResource($contact->load(['manager', 'projects:id,name'])))
            ->response()->setStatusCode(Response::HTTP_CREATED);
    }

    public function update(StoreContactRequest $request, Contact $contact): ContactResource
    {
        $this->authorize('update', $contact);

        DB::transaction(function () use ($request, $contact) {
            $contact->update($this->attributes($request->validated(), $contact));
            if ($request->has('project_ids')) {
                $contact->projects()->sync($request->validated('project_ids', []));
            }
        });

        return new ContactResource($contact->refresh()->load(['manager', 'projects:id,name']));
    }

    public function destroy(Contact $contact): Response
    {
        $this->authorize('delete', $contact);
        $contact->delete();

        return response()->noContent();
    }

    public function export(Request $request): StreamedResponse
    {
        $this->authorize('viewAny', Contact::class);

        $rows = $this->filtered($request)->with('manager')->orderBy('name')->lazy()
            ->map(fn (Contact $c) => [
                $c->group->value, $c->name, $c->designation, $c->department, $c->organisation,
                $c->email, $c->phone, $c->website, implode('; ', $c->tags ?? []), $c->manager?->name,
            ]);

        return Csv::download('contacts.csv', [
            'Group', 'Name', 'Designation', 'Department', 'Organisation', 'Email', 'Phone', 'Website', 'Tags', 'Relationship manager',
        ], $rows);
    }

    private function filtered(Request $request): Builder
    {
        $data = $request->validate([
            'group' => ['nullable', Rule::enum(ContactGroup::class)],
            'search' => ['nullable', 'string', 'max:255'],
            'organisation' => ['nullable', 'string', 'max:150'],
            'archived' => ['nullable', 'boolean'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:200'],
        ]);

        return Contact::query()
            ->search($data['search'] ?? null)
            ->when($data['group'] ?? null, fn (Builder $q, $group) => $q->where('group', $group))
            ->when($data['organisation'] ?? null, fn (Builder $q, $org) => $q->where('organisation', $org))
            ->when(
                $request->boolean('archived'),
                fn (Builder $q) => $q->whereNotNull('archived_at'),
                fn (Builder $q) => $q->whereNull('archived_at'),
            );
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function attributes(array $data, ?Contact $existing = null): array
    {
        $attrs = collect($data)->except(['project_ids', 'archived'])->all();
        if (array_key_exists('archived', $data)) {
            $attrs['archived_at'] = $data['archived'] ? ($existing?->archived_at ?? now()) : null;
        }

        return $attrs;
    }
}
