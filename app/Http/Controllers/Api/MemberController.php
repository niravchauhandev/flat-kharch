<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role;
use Throwable;

class MemberController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = User::query();

        if ($request->filled('search')) {
            $search = $request->input('search');
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('email', 'like', "%{$search}%")
                  ->orWhere('phone', 'like', "%{$search}%");
            });
        }

        if ($request->filled('role')) {
            $query->where('role', $request->input('role'));
        }

        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }

        $members = $query->latest()->get()->map(function ($user) {
            return [
                'id'         => $user->id,
                'name'       => $user->name,
                'email'      => $user->email,
                'phone'      => $user->phone,
                'role'       => $user->role,
                'is_admin'   => $user->isAdmin(),
                'status'     => $user->status,
                'is_active'  => $user->is_active,
                'avatar_url' => $user->avatar_url,
                'created_at' => $user->created_at->format('Y-m-d H:i:s'),
            ];
        });

        return response()->json([
            'success' => true,
            'data'    => $members,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        if (!$request->user()->can('user add')) {
            return response()->json(['success' => false, 'message' => 'Unauthorized access.'], 403);
        }

        $validated = $request->validate([
            'name'     => 'required|string|max:100',
            'email'    => 'required|email|max:150|unique:users,email',
            'phone'    => 'required|digits:10|unique:users,phone',
            'role'     => 'required|in:1,2',
            'password' => 'required|string|min:6',
            'avatar'   => 'nullable|image|mimes:jpeg,png,jpg|max:2048',
            'status'   => 'required|in:1,2',
        ], $this->validationMessages());

        $avatarPath = null;

        DB::beginTransaction();
        try {
            $avatarPath = $this->uploadAvatar($request);
            $roleId = (int) $validated['role'];
            $status = (int) $validated['status'];

            $user = User::create([
                'name'      => trim($validated['name']),
                'email'     => trim($validated['email']),
                'phone'     => trim($validated['phone']),
                'role'      => $roleId,
                'password'  => Hash::make($validated['password']),
                'avatar'    => $avatarPath,
                'is_active' => $status,
                'status'    => $status,
            ]);

            $this->syncMemberRole($user, $roleId);
            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Member added successfully.',
                'data'    => $this->formatMember($user),
            ], 201);
        } catch (Throwable $exception) {
            DB::rollBack();
            if ($avatarPath && File::exists(public_path($avatarPath))) {
                File::delete(public_path($avatarPath));
            }

            return response()->json([
                'success' => false,
                'message' => 'Failed to add member. Please try again.',
            ], 500);
        }
    }

    public function show($id): JsonResponse
    {
        $user = User::findOrFail($id);

        return response()->json([
            'success' => true,
            'data'    => $this->formatMember($user),
        ]);
    }

    public function update(Request $request, $id): JsonResponse
    {
        if (!$request->user()->can('user edit')) {
            return response()->json(['success' => false, 'message' => 'Unauthorized access.'], 403);
        }

        $user = User::findOrFail($id);

        $validated = $request->validate([
            'name'     => 'required|string|max:100',
            'email'    => 'required|email|max:150|unique:users,email,' . $user->id,
            'phone'    => 'required|digits:10|unique:users,phone,' . $user->id,
            'role'     => 'required|in:1,2',
            'password' => 'nullable|string|min:6',
            'avatar'   => 'nullable|image|mimes:jpeg,png,jpg|max:2048',
            'status'   => 'required|in:1,2',
        ], $this->validationMessages());

        $roleId = (int) $validated['role'];
        $status = (int) $validated['status'];

        // Prevent self-demotion or self-deactivation by the logged-in admin
        if ($request->user()->id === $user->id) {
            if ($roleId !== 1 || $status !== 1) {
                return response()->json([
                    'success' => false,
                    'message' => 'You cannot change your own admin role or deactivate yourself.',
                ], 422);
            }
        }

        $newAvatarPath = null;
        $oldAvatarPath = $user->avatar;

        DB::beginTransaction();
        try {
            if ($request->hasFile('avatar')) {
                $newAvatarPath = $this->uploadAvatar($request);
                $user->avatar = $newAvatarPath;
            }

            $user->name      = trim($validated['name']);
            $user->email     = trim($validated['email']);
            $user->phone     = trim($validated['phone']);
            $user->role      = $roleId;
            $user->status    = $status;
            $user->is_active = $status;

            if (!empty($validated['password'])) {
                $user->password = Hash::make($validated['password']);
            }

            $user->save();
            $this->syncMemberRole($user, $roleId);
            DB::commit();

            if ($newAvatarPath && $oldAvatarPath && File::exists(public_path($oldAvatarPath))) {
                File::delete(public_path($oldAvatarPath));
            }

            return response()->json([
                'success' => true,
                'message' => 'Member details updated successfully.',
                'data'    => $this->formatMember($user),
            ]);
        } catch (Throwable $exception) {
            DB::rollBack();
            if ($newAvatarPath && File::exists(public_path($newAvatarPath))) {
                File::delete(public_path($newAvatarPath));
            }

            return response()->json([
                'success' => false,
                'message' => 'Failed to update member details. Please try again.',
            ], 500);
        }
    }

    public function destroy(Request $request, $id): JsonResponse
    {
        if (!$request->user()->can('user delete')) {
            return response()->json(['success' => false, 'message' => 'Unauthorized access.'], 403);
        }

        $user = User::findOrFail($id);

        if ($request->user()->id === $user->id) {
            return response()->json([
                'success' => false,
                'message' => 'You cannot delete your own account.',
            ], 422);
        }

        $avatarPath = $user->avatar;

        DB::beginTransaction();
        try {
            $user->delete();
            DB::commit();

            if ($avatarPath && File::exists(public_path($avatarPath))) {
                File::delete(public_path($avatarPath));
            }

            return response()->json([
                'success' => true,
                'message' => 'Member deleted successfully.',
            ]);
        } catch (Throwable $exception) {
            DB::rollBack();

            return response()->json([
                'success' => false,
                'message' => 'Failed to delete member. Please try again.',
            ], 500);
        }
    }

    public function toggleStatus(Request $request, $id): JsonResponse
    {
        if (!$request->user()->can('user status')) {
            return response()->json(['success' => false, 'message' => 'Unauthorized access.'], 403);
        }

        $user = User::findOrFail($id);

        if ($request->user()->id === $user->id) {
            return response()->json([
                'success' => false,
                'message' => 'You cannot deactivate your own account.',
            ], 422);
        }

        $newStatus = ($user->status == 1) ? 2 : 1;

        DB::beginTransaction();
        try {
            $user->status = $newStatus;
            $user->is_active = $newStatus;
            $user->save();
            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Member status updated.',
                'status'  => $newStatus,
            ]);
        } catch (Throwable $exception) {
            DB::rollBack();

            return response()->json([
                'success' => false,
                'message' => 'Failed to update member status. Please try again.',
            ], 500);
        }
    }

    private function validationMessages(): array
    {
        return [
            'name.required'     => 'Full name is required.',
            'email.required'    => 'Email address is required.',
            'email.email'       => 'Please enter a valid email address.',
            'email.unique'      => 'This email is already registered with another member.',
            'phone.required'    => 'Mobile number is required.',
            'phone.digits'      => 'Mobile number must be exactly 10 digits.',
            'phone.unique'      => 'This mobile number is already registered with another member.',
            'password.required' => 'Password is required.',
            'password.min'      => 'Password must be at least 6 characters.',
            'role.required'     => 'Role is required.',
            'role.in'           => 'Please select a valid role.',
            'status.required'   => 'Status is required.',
            'status.in'         => 'Please select a valid status.',
            'avatar.image'      => 'Profile photo must be an image.',
            'avatar.mimes'      => 'Only PNG, JPG, and JPEG images are allowed.',
            'avatar.max'        => 'Profile photo size must not exceed 2MB.',
        ];
    }

    private function uploadAvatar(Request $request): ?string
    {
        if (!$request->hasFile('avatar')) {
            return null;
        }

        $file = $request->file('avatar');
        $uploadPath = public_path('backend/upload/userprofile');

        if (!File::isDirectory($uploadPath)) {
            File::makeDirectory($uploadPath, 0777, true, true);
        }

        $avatarName = 'user_' . time() . '_' . uniqid() . '.' . $file->getClientOriginalExtension();
        $file->move($uploadPath, $avatarName);

        return 'backend/upload/userprofile/' . $avatarName;
    }

    private function syncMemberRole(User $user, int $roleId): void
    {
        $roleName = ($roleId === 1) ? 'Admin' : 'Member';
        $role = Role::firstOrCreate(['name' => $roleName, 'guard_name' => 'web']);
        $user->syncRoles([$role]);
    }

    private function formatMember(User $user): array
    {
        return [
            'id'         => $user->id,
            'name'       => $user->name,
            'email'      => $user->email,
            'phone'      => $user->phone,
            'role'       => $user->role,
            'is_admin'   => $user->isAdmin(),
            'status'     => $user->status,
            'is_active'  => $user->is_active,
            'avatar_url' => $user->avatar_url,
            'created_at' => $user->created_at?->format('Y-m-d H:i:s'),
        ];
    }
}
