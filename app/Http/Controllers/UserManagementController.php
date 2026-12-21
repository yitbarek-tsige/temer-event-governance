<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

class UserManagementController extends Controller
{
    private const ROLES = [
        'employee' => 'Employee',
        'dept_head' => 'Department Head',
        'ld_manager' => 'L&D Manager',
        'pc_director' => 'P&C Director',
        'csco' => 'CCSO',
        'coo' => 'COO',
        'event' => 'Event Coordinator',
        'system_admin' => 'System Administrator',
    ];

    public function index(): View
    {
        return $this->userListView();
    }

    public function edit(User $user): View
    {
        return $this->userListView($user);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate($this->rules());
        User::create($data);

        return redirect()->route('admin.users.index')->with('ok', 'User created.');
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        $data = $request->validate($this->rules($user));
        $roles = $data['roles'];
        $updated = DB::transaction(function () use ($user, $data, $roles): bool {
            $administrators = User::whereJsonContains('roles', 'system_admin')
                ->orderBy('id')
                ->lockForUpdate()
                ->get();
            $user = User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            $isRemovingLastAdministrator = in_array('system_admin', $user->roles ?? [], true)
                && ! in_array('system_admin', $roles, true)
                && $administrators->count() <= 1;

            if ($isRemovingLastAdministrator) {
                return false;
            }

            $password = $data['password'] ?? null;
            unset($data['password']);
            $user->fill($data);
            if ($password !== null) {
                $user->password = $password;
            }
            $user->save();

            return true;
        });

        if (! $updated) {
            return back()->withInput()->withErrors([
                'roles' => 'At least one system administrator must remain.',
            ]);
        }

        if ($request->user()->is($user) && ! in_array('system_admin', $roles, true)) {
            return redirect('/')->with('ok', 'Your account was updated.');
        }

        return redirect()->route('admin.users.index')->with('ok', 'User updated.');
    }

    private function userListView(?User $editingUser = null): View
    {
        return view('admin.users', [
            'users' => User::query()->orderBy('name')->paginate(25),
            'roles' => self::ROLES,
            'editingUser' => $editingUser,
        ]);
    }

    private function rules(?User $user = null): array
    {
        $emailRule = Rule::unique('users', 'email');
        if ($user !== null) {
            $emailRule->ignore($user->id);
        }

        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', $emailRule],
            'department' => ['nullable', 'string', 'max:255'],
            'roles' => ['required', 'array', 'min:1'],
            'roles.*' => ['required', 'string', 'distinct', Rule::in(array_keys(self::ROLES))],
            'password' => [
                $user === null ? 'required' : 'nullable',
                'confirmed',
                Password::min(12)->mixedCase()->numbers()->symbols(),
            ],
        ];
    }
}
