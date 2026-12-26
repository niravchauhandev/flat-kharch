<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\MemberService;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Throwable;

class MemberController extends Controller
{
    public function __construct(protected MemberService $memberService)
    {
    }

    public function index(Request $request): JsonResponse
    {
        $result = $this->memberService->getPaginatedMembers([
            'search'   => $request->input('search', ''),
            'role'     => $request->input('role', ''),
            'status'   => $request->input('status', ''),
            'per_page' => $request->input('per_page', 10),
        ]);

        return response()->json([
            'status'    => 'success',
            'data'       => $result['members'],
            'summary'    => $result['summary'],
            'pagination' => $result['pagination'],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        if (!$request->user()->can('user add')) {
            return response()->json(['status' => 'error', 'message' => 'Unauthorized access.'], 403);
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

        try {
            $user = $this->memberService->createMember($validated, (int) $request->user()->id, $request->file('avatar'));

            return response()->json([
                'status' => 'success',
                'message' => 'Member added successfully.',
                'data'    => $this->memberService->formatMember($user),
            ], 201);
        } catch (Exception $exception) {
            if ($exception->getCode() === 422) {
                return response()->json([
                    'status' => 'error',
                    'message' => $exception->getMessage(),
                ], 422);
            }

            return response()->json([
                'status' => 'error',
                'message' => 'Failed to add member. Please try again.',
            ], 500);
        } catch (Throwable) {
            return response()->json([
                'status' => 'error',
                'message' => 'Failed to add member. Please try again.',
            ], 500);
        }
    }

    public function show($id): JsonResponse
    {
        $user = $this->memberService->getMemberById((int) $id);

        return response()->json([
            'status' => 'success',
            'data'    => $this->memberService->formatMember($user),
        ]);
    }

    public function update(Request $request, $id): JsonResponse
    {
        if (!$request->user()->can('user edit')) {
            return response()->json(['status' => 'error', 'message' => 'Unauthorized access.'], 403);
        }

        $memberId = (int) $id;
        $user = $this->memberService->getMemberById($memberId);

        $validated = $request->validate([
            'name'     => 'required|string|max:100',
            'email'    => 'required|email|max:150|unique:users,email,' . $user->id,
            'phone'    => 'required|digits:10|unique:users,phone,' . $user->id,
            'role'     => 'required|in:1,2',
            'password' => 'nullable|string|min:6',
            'avatar'   => 'nullable|image|mimes:jpeg,png,jpg|max:2048',
            'status'   => 'required|in:1,2',
        ], $this->validationMessages());

        try {
            $updated = $this->memberService->updateMember(
                $memberId,
                $validated,
                (int) $request->user()->id,
                $request->file('avatar')
            );

            return response()->json([
                'status' => 'success',
                'message' => 'Member details updated successfully.',
                'data'    => $this->memberService->formatMember($updated),
            ]);
        } catch (Exception $exception) {
            if ($exception->getCode() === 422) {
                return response()->json([
                    'status' => 'error',
                    'message' => $exception->getMessage(),
                ], 422);
            }

            return response()->json([
                'status' => 'error',
                'message' => 'Failed to update member details. Please try again.',
            ], 500);
        } catch (Throwable) {
            return response()->json([
                'status' => 'error',
                'message' => 'Failed to update member details. Please try again.',
            ], 500);
        }
    }

    public function destroy(Request $request, $id): JsonResponse
    {
        if (!$request->user()->can('user delete')) {
            return response()->json(['status' => 'error', 'message' => 'Unauthorized access.'], 403);
        }

        try {
            $this->memberService->deleteMember((int) $id, (int) $request->user()->id);

            return response()->json([
                'status' => 'success',
                'message' => 'Member deleted successfully.',
            ]);
        } catch (Exception $exception) {
            if ($exception->getCode() === 422) {
                return response()->json([
                    'status' => 'error',
                    'message' => $exception->getMessage(),
                ], 422);
            }

            return response()->json([
                'status' => 'error',
                'message' => 'Failed to delete member. Please try again.',
            ], 500);
        } catch (Throwable) {
            return response()->json([
                'status' => 'error',
                'message' => 'Failed to delete member. Please try again.',
            ], 500);
        }
    }

    public function toggleStatus(Request $request, $id): JsonResponse
    {
        if (!$request->user()->can('user status')) {
            return response()->json(['status' => 'error', 'message' => 'Unauthorized access.'], 403);
        }

        try {
            $newStatus = $this->memberService->toggleMemberStatus((int) $id, (int) $request->user()->id);

            return response()->json([
                'status'  => 'success',
                'message' => 'Member status updated.',
                'data'    => ['member_status' => $newStatus],
            ]);
        } catch (Exception $exception) {
            if ($exception->getCode() === 422) {
                return response()->json([
                    'status' => 'error',
                    'message' => $exception->getMessage(),
                ], 422);
            }

            return response()->json([
                'status' => 'error',
                'message' => 'Failed to update member status. Please try again.',
            ], 500);
        } catch (Throwable) {
            return response()->json([
                'status' => 'error',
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
}
