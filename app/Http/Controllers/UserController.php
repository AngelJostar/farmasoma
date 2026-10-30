<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\Marketing;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class UserController extends Controller
{
    public function index(Request $request)
    {
        $stats = ['Usuarios registrados' => User::count(), 'Usuarios activos' => User::where('active', true)->count(), 'Superadministradores' => User::where('role', 'superadmin')->count(), 'Tu rol' => User::ROLES[$request->user()->role]];
        $items = User::when($request->filled('q'), fn ($q) => $q->where(fn ($s) => $s->where('name', 'like', '%'.$request->input('q').'%')->orWhere('username', 'like', '%'.$request->input('q').'%')->orWhere('email', 'like', '%'.$request->input('q').'%')))->when($request->filled('role'), fn ($q) => $q->where('role', $request->input('role')))->orderBy('name')->paginate(20)->withQueryString();

        return view('marketing.users', Marketing::scope($request) + compact('stats', 'items'));
    }

    public function create(Request $request)
    {
        abort_unless($request->user()->role === 'superadmin', 403);

        return view('marketing.user-form', Marketing::scope($request) + ['entity' => new User(['role' => 'viewer', 'active' => true])]);
    }

    public function edit(Request $request, User $user)
    {
        abort_unless($request->user()->role === 'superadmin', 403);

        return view('marketing.user-form', Marketing::scope($request) + ['entity' => $user]);
    }

    public function store(Request $request)
    {
        return $this->save($request, new User);
    }

    public function update(Request $request, User $user)
    {
        return $this->save($request, $user);
    }

    private function save(Request $request, User $user)
    {
        abort_unless($request->user()->role === 'superadmin', 403);
        $request->merge(['username' => Str::lower(trim((string) $request->input('username')))]);
        $data = $request->validate(['name' => ['required', 'string', 'max:200'], 'username' => ['required', 'alpha_dash:ascii', 'max:160', Rule::unique('users')->ignore($user->id)], 'email' => ['nullable', 'email', 'max:255', Rule::unique('users')->ignore($user->id)], 'password' => [$user->exists ? 'nullable' : 'required', 'string', 'min:'.User::MIN_PASSWORD_LENGTH, 'max:1024', 'confirmed'], 'role' => ['required', Rule::in(array_keys(User::ROLES))], 'active' => ['required', 'boolean']]);
        if (empty($data['password'])) {
            unset($data['password']);
        }
        if (empty($data['email'])) {
            $data['email'] = $data['username'].'@farmasoma.local';
        }
        DB::transaction(function () use ($user, $data) {
            $admins = User::where('role', 'superadmin')->where('active', true)->lockForUpdate()->get();
            if ($user->exists && $user->role === 'superadmin' && $user->active && ($data['role'] !== 'superadmin' || ! $data['active']) && $admins->count() <= 1) {
                throw ValidationException::withMessages(['role' => 'Debe conservarse al menos un superadministrador activo.']);
            }
            $user->fill($data)->save();
        });

        return redirect()->route('marketing.users.index')->with('status','Usuario guardado.');
    }
}
