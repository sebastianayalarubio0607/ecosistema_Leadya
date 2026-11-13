<?php

namespace App\Livewire\Admin;

use App\Models\User;
use App\Models\UserActivityLog;
use App\Services\AccessControl\AccessControlService;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.app')]
class UserProfile extends Component
{
    public User $user;

    public function mount(User $user): void
    {
        abort_unless(auth()->user()?->hasPermission('leadsya.usuarios.ver'), 403);
        app(AccessControlService::class)->assertCanManageTarget(auth()->user(), $user);
        $this->user = $user;
    }

    public function render()
    {
        app(AccessControlService::class)->assertCanManageTarget(auth()->user(), $this->user);

        return view('livewire.admin.user-profile', [
            'profileUser' => $this->user->load(['roles', 'customers', 'permissions']),
            'activityLogs' => UserActivityLog::query()
                ->where('actor_user_id', $this->user->id)
                ->latest('created_at')
                ->paginate(15),
        ]);
    }
}
