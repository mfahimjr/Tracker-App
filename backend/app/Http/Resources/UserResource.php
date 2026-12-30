<?php

namespace App\Http\Resources;

use App\Models\Announcement;
use App\Models\Contact;
use App\Models\Invitation;
use App\Models\LeaveRequest;
use App\Models\Project;
use App\Models\Reminder;
use App\Models\User;
use App\Support\Preferences;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The signed-in user with Preferences and Abilities (spec 1.1, 21.1).
 *
 * @mixin User
 */
class UserResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'phone' => $this->phone,
            'state' => $this->state,
            'role' => $this->getRoleNames()->first(),
            'photo_url' => self::photoUrl($this->resource),
            'preferences' => Preferences::for($this->resource),
            // False until the user first saves a theme, so the browser keeps its current theme
            // and moves it to the account instead of taking the System default.
            'theme_saved' => isset($this->notification_settings['theme']),
            'abilities' => self::abilities($this->resource),
        ];
    }

    /**
     * Private photo served through the API. The file name changes with each upload,
     * so the version parameter busts browser caches (spec 2.6, 2.9).
     */
    public static function photoUrl(User $user): ?string
    {
        if (! $user->photo_path) {
            return null;
        }

        return '/api/v1/users/'.$user->id.'/photo?v='.substr(hash('sha256', $user->photo_path), 0, 12);
    }

    /**
     * Each Ability is the decision of the Policy that authorises the matching endpoint (spec 21.1, 21.2).
     *
     * @return array<string, bool>
     */
    public static function abilities(User $user): array
    {
        return [
            'create_project' => $user->can('create', Project::class),
            // A task is created under a project the user may view (TaskPolicy::create).
            'create_task' => Project::query()->visibleTo($user)->exists(),
            'apply_leave' => $user->can('create', LeaveRequest::class),
            'create_contact' => $user->can('create', Contact::class),
            'create_reminder' => $user->can('create', Reminder::class),
            'remind_others' => $user->can('remindOthers', Reminder::class),
            'create_announcement' => $user->can('create', Announcement::class),
            'manage_invitations' => $user->can('manage', Invitation::class),
        ];
    }
}
