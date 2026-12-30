<?php

namespace App\Http\Requests;

use App\Enums\AccessLevel;
use App\Models\Folder;
use App\Models\User;
use App\Support\DirectoryAccess;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * One Grant for a role or a user (tracker-2-phase4-directories, requirements 5.3 and 5.4). Staff cannot be
 * granted access inside a Managers only tree.
 */
class UpdateFolderGrantRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var Folder $folder */
        $folder = $this->route('folder');
        Gate::authorize('manage', $folder);

        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'role' => ['nullable', 'required_without:user_id', 'prohibits:user_id', Rule::in(['Admin', 'Staff'])],
            'user_id' => ['nullable', 'required_without:role', 'prohibits:role', 'integer', Rule::exists('users', 'id')->where('is_active', true)],
            'level' => ['required', Rule::enum(AccessLevel::class)],
        ];
    }

    /**
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            /** @var Folder $folder */
            $folder = $this->route('folder');
            if (! app(DirectoryAccess::class)->isRestricted($folder)) {
                return;
            }
            $toStaff = $this->input('role') === 'Staff'
                || ($this->input('user_id') && ! app(DirectoryAccess::class)->isManager(User::findOrFail((int) $this->input('user_id'))));
            if ($toStaff) {
                $validator->errors()->add('role', 'This folder is restricted to Managers. Staff cannot be given access.');
            }
        }];
    }
}
