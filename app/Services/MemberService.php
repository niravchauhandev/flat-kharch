<?php

namespace App\Services;

use App\Models\User;
use Exception;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use App\Services\CloudStorageService;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role;
use Throwable;

class MemberService
{
    private const AVATAR_DIRECTORY = 'backend/upload/userprofile';
    private const ALLOWED_EXTENSIONS = ['jpg', 'jpeg', 'png'];

    public function getPaginatedMembers(array $filters = []): array
    {
        $perPage = max(1, min(100, (int) ($filters['per_page'] ?? 10)));
        $search = trim((string) ($filters['search'] ?? ''));

        $query = User::where('status', '!=', 3);

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('phone', 'like', "%{$search}%");
            });
        }

        if (isset($filters['role']) && $filters['role'] !== '') {
            $query->where('role', (int) $filters['role']);
        }

        if (isset($filters['status']) && $filters['status'] !== '') {
            $query->where('status', (int) $filters['status']);
        }

        $paginator = $query->orderByDesc('id')->paginate($perPage);

        $members = collect($paginator->items())
            ->map(fn (User $user) => $this->formatMember($user))
            ->values();

        return [
            'members' => $members,
            'summary' => [
                'total'  => User::where('status', '!=', 3)->count(),
                'active' => User::where('status', 1)->count(),
                'admin'  => User::where('role', 1)->where('status', '!=', 3)->count(),
            ],
            'pagination' => [
                'current_page' => $paginator->currentPage(),
                'last_page'    => $paginator->lastPage(),
                'per_page'     => $paginator->perPage(),
                'total'        => $paginator->total(),
                'from'         => $paginator->firstItem() ?? 0,
                'to'           => $paginator->lastItem() ?? 0,
            ],
        ];
    }

    public function getMemberById(int $id): User
    {
        return User::where('status', '!=', 3)->findOrFail($id);
    }

    public function createMember(array $data, int $actorUserId, ?UploadedFile $avatarFile = null): User
    {
        $avatarPath = null;

        DB::beginTransaction();
        try {
            if ($avatarFile) {
                $avatarPath = $this->storeAvatar($avatarFile);
            }

            $roleId = (int) $data['role'];
            $status = (int) $data['status'];

            $user = User::create([
                'name'       => trim($data['name']),
                'email'      => trim($data['email']),
                'phone'      => trim($data['phone']),
                'role'       => $roleId,
                'password'   => Hash::make($data['password']),
                'avatar'     => $avatarPath,
                'is_active'  => $status,
                'status'     => $status,
                'added_by'   => $actorUserId,
                'updated_by' => $actorUserId,
            ]);

            $this->syncMemberRole($user, $roleId);
            DB::commit();

            return $user;
        } catch (Throwable $exception) {
            DB::rollBack();
            if ($avatarPath) {
                $this->deleteAvatarFile($avatarPath);
            }

            throw $exception;
        }
    }

    public function updateMember(int $id, array $data, int $actorUserId, ?UploadedFile $avatarFile = null): User
    {
        $user = User::where('status', '!=', 3)->findOrFail($id);
        $roleId = (int) $data['role'];
        $status = (int) $data['status'];

        if ($actorUserId === $user->id && ($roleId !== 1 || $status !== 1)) {
            throw new Exception('You cannot change your own admin role or deactivate yourself.', 422);
        }

        $newAvatarPath = null;
        $oldAvatarPath = $user->avatar;

        DB::beginTransaction();
        try {
            if ($avatarFile) {
                $newAvatarPath = $this->storeAvatar($avatarFile);
                $user->avatar = $newAvatarPath;
            }

            $user->name       = trim($data['name']);
            $user->email      = trim($data['email']);
            $user->phone      = trim($data['phone']);
            $user->role       = $roleId;
            $user->status     = $status;
            $user->is_active  = $status;
            $user->updated_by = $actorUserId;

            if (!empty($data['password'])) {
                $user->password = Hash::make($data['password']);
            }

            $user->save();
            $this->syncMemberRole($user, $roleId);
            DB::commit();

            if ($newAvatarPath && $oldAvatarPath) {
                $this->deleteAvatarFile($oldAvatarPath);
            }

            return $user;
        } catch (Throwable $exception) {
            DB::rollBack();
            if ($newAvatarPath) {
                $this->deleteAvatarFile($newAvatarPath);
            }

            throw $exception;
        }
    }

    public function deleteMember(int $id, int $actorUserId): void
    {
        $user = User::where('status', '!=', 3)->findOrFail($id);

        if ($actorUserId === $user->id) {
            throw new Exception('You cannot delete your own account.', 422);
        }

        DB::beginTransaction();
        try {
            $user->status = 3;
            $user->is_active = 2;
            $user->updated_by = $actorUserId;
            $user->save();
            $user->tokens()->delete();
            DB::commit();
        } catch (Throwable $exception) {
            DB::rollBack();
            throw $exception;
        }
    }

    public function toggleMemberStatus(int $id, int $actorUserId): int
    {
        $user = User::where('status', '!=', 3)->findOrFail($id);

        if ($actorUserId === $user->id) {
            throw new Exception('You cannot deactivate your own account.', 422);
        }

        $newStatus = ((int) $user->status === 1) ? 2 : 1;

        DB::beginTransaction();
        try {
            $user->status = $newStatus;
            $user->is_active = $newStatus;
            $user->updated_by = $actorUserId;
            $user->save();
            DB::commit();

            return $newStatus;
        } catch (Throwable $exception) {
            DB::rollBack();
            throw $exception;
        }
    }

    public function formatMember(User $user): array
    {
        return [
            'id'         => $user->id,
            'name'       => $user->name,
            'email'      => $user->email,
            'phone'      => $user->phone,
            'role'       => $user->role,
            'is_admin'   => $user->isAdmin(),
            'status'     => $user->status,
            'avatar_url' => $user->avatar_url,
            'created_at' => $user->created_at?->format('Y-m-d H:i:s') ?? '-',
        ];
    }

    private function storeAvatar(UploadedFile $file): string
    {
        $filename = app(CloudStorageService::class)->storeUploadedFile(
            $file,
            self::AVATAR_DIRECTORY,
            'user',
            self::ALLOWED_EXTENSIONS,
            'WebP images are not allowed. Only PNG, JPG, and JPEG images are allowed.'
        );

        return self::AVATAR_DIRECTORY . '/' . $filename;
    }

    private function deleteAvatarFile(string $relativePath): void
    {
        app(CloudStorageService::class)->deleteFile(self::AVATAR_DIRECTORY, $relativePath);
    }

    private function syncMemberRole(User $user, int $roleId): void
    {
        $roleName = ($roleId === 1) ? 'Admin' : 'Member';
        $role = Role::firstOrCreate(['name' => $roleName, 'guard_name' => 'web']);
        $user->syncRoles([$role]);
    }
}
