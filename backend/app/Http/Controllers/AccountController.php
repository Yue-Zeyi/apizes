<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\User;
use App\Models\UserIdentityVerification;
use App\Rules\StrongPassword;
use App\Services\Audit\AuditService;
use App\Support\ApiResponse;
use Illuminate\Contracts\Auth\Guard;
use Illuminate\Database\Connection;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;

class AccountController extends Controller
{
    public function show(Request $request)
    {
        $user = $request->user()->load('roles');
        return ApiResponse::success([
            'profile' => $this->profile($user),
            'identity' => $this->identity($user->identityVerification),
            'security' => $this->securityData($request),
        ]);
    }

    public function updateProfile(Request $request, AuditService $audit)
    {
        $user = $request->user();
        $data = $request->validate([
            'email' => ['required_without:phone', 'nullable', 'email', 'max:128', Rule::unique('users', 'email')->ignore($user->id)],
            'phone' => ['required_without:email', 'nullable', 'string', 'max:32', 'regex:/^1[3-9][0-9]{9}$/', Rule::unique('users', 'phone')->ignore($user->id)],
            'avatar' => ['nullable', 'url', 'max:500'],
        ]);
        $before = $this->profile($user);
        $user->forceFill($data)->save();
        $audit->record('account.profile.update', 'user', $user, $before, '更新个人资料');
        return ApiResponse::success(['profile' => $this->profile($user->fresh())]);
    }

    public function updatePassword(Request $request, AuditService $audit)
    {
        $data = $request->validate([
            'current_password' => ['required', 'string'],
            'password' => ['required', 'confirmed', 'string', new StrongPassword([
                $request->user()->username,
                $request->user()->email,
                $request->user()->phone,
            ])],
        ]);
        $user = $request->user();
        if (! Hash::check($data['current_password'], $user->password)) {
            return ApiResponse::error('PASSWORD_INVALID', '当前密码不正确', 422);
        }
        if (Hash::check($data['password'], $user->password)) {
            return ApiResponse::error('PASSWORD_UNCHANGED', '新密码不能与当前密码相同', 422);
        }
        DB::transaction(function () use ($user, $data, $audit): void {
            $user->forceFill(['password' => $data['password']])->save();
            $user->tokens()->delete();
            if ($this->sessionTableExists()) {
                $this->sessionConnection()->table($this->sessionTable())
                    ->where('user_id', $user->id)
                    ->delete();
            }
            $audit->record('account.password.update', 'user', $user, null, '修改密码并撤销全部登录会话');
        });
        if (Auth::guard('web')->check() && $request->hasSession()) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }
        $resolvedGuard = app(Guard::class);
        // DatabaseSessionHandler reads this resolved guard when persisting user_id metadata.
        if (method_exists($resolvedGuard, 'forgetUser')) {
            $resolvedGuard->forgetUser();
        }

        return ApiResponse::success(['password_updated' => true, 'sessions_revoked' => true]);
    }

    public function submitIdentity(Request $request, AuditService $audit)
    {
        $data = $request->validate([
            'real_name' => ['required', 'string', 'min:2', 'max:64'],
            'id_number' => ['required', 'string', 'regex:/^(\\d{15}|\\d{17}[0-9Xx])$/'],
            'mobile' => ['required', 'regex:/^1[3-9][0-9]{9}$/'],
        ]);
        $user = $request->user();
        $idNumber = strtoupper(trim($data['id_number']));
        $masked = strlen($idNumber) === 18
            ? substr($idNumber, 0, 4).'**********'.substr($idNumber, -4)
            : substr($idNumber, 0, 3).'********'.substr($idNumber, -4);
        $mobile = $data['mobile'];
        $mobileMasked = substr($mobile, 0, 3).'****'.substr($mobile, -4);
        $payload = [
            'real_name_ciphertext' => Crypt::encryptString(trim($data['real_name'])),
            'id_number_ciphertext' => Crypt::encryptString($idNumber),
            'id_number_hash' => hash('sha256', $idNumber),
            'id_number_masked' => $masked,
            'mobile_masked' => $mobileMasked,
            'status' => 'pending',
            'reject_reason' => null,
            'submitted_at' => now(),
            'reviewed_at' => null,
            'reviewer_user_id' => null,
        ];
        try {
            $verification = DB::transaction(function () use ($user, $payload) {
                DB::table('users')->where('id', $user->id)->lockForUpdate()->first();
                $existing = UserIdentityVerification::query()
                    ->where('user_id', $user->id)
                    ->lockForUpdate()
                    ->first();
                if ($existing?->status === 'approved') {
                    throw new \RuntimeException('IDENTITY_ALREADY_APPROVED');
                }
                $duplicate = UserIdentityVerification::query()
                    ->where('id_number_hash', $payload['id_number_hash'])
                    ->where('user_id', '<>', $user->id)
                    ->lockForUpdate()
                    ->exists();
                if ($duplicate) {
                    throw new \RuntimeException('IDENTITY_ID_IN_USE');
                }
                if ($existing) {
                    $existing->forceFill($payload)->save();
                    return $existing->fresh();
                }
                return UserIdentityVerification::query()->create(['user_id' => $user->id] + $payload);
            }, 3);
        } catch (QueryException $exception) {
            if ((string) $exception->getCode() === '23000'
                && str_contains($exception->getMessage(), 'uk_identity_verifications_id_hash')) {
                return ApiResponse::error('IDENTITY_ID_IN_USE', '该证件已绑定其他账户', 422);
            }
            throw $exception;
        } catch (\RuntimeException $exception) {
            if ($exception->getMessage() === 'IDENTITY_ALREADY_APPROVED') {
                return ApiResponse::error('IDENTITY_ALREADY_APPROVED', '实名认证已通过，不能重复提交', 422);
            }
            if ($exception->getMessage() === 'IDENTITY_ID_IN_USE') {
                return ApiResponse::error('IDENTITY_ID_IN_USE', '该证件已绑定其他账户', 422);
            }
            throw $exception;
        }
        $audit->record('account.identity.submit', 'identity_verification', $verification, null, '提交实名认证资料');
        return ApiResponse::success(['identity' => $this->identity($verification)], 201);
    }

    public function security(Request $request)
    {
        return ApiResponse::success($this->securityData($request));
    }

    public function revokeSession(Request $request, string $session, AuditService $audit)
    {
        if (str_starts_with($session, 'token_')) {
            return $this->revokeTokenSession($request, $session, $audit);
        }
        if (! str_starts_with($session, 'session_')) {
            abort(404);
        }

        $currentSessionId = $this->currentBrowserSessionId($request);
        if ($currentSessionId && hash_equals($this->browserSessionPublicId($currentSessionId), $session)) {
            return ApiResponse::error('CURRENT_SESSION_REVOKE_FORBIDDEN', '当前会话请使用退出登录操作', 422);
        }
        $row = $this->findOwnedBrowserSession($request->user()->id, $session);
        if (! $row) {
            abort(404);
        }
        DB::transaction(function () use ($audit, $request, $row, $session): void {
            $deleted = $this->sessionConnection()->table($this->sessionTable())
                ->where('id', $row->id)
                ->where('user_id', $request->user()->id)
                ->delete();
            abort_unless($deleted === 1, 404);
            $audit->record('account.session.revoke', 'browser_session', null, [
                'id' => $session,
                'device_name' => $this->deviceName($row->user_agent),
                'last_activity_at' => $this->timestampIso((int) $row->last_activity),
            ], '撤销指定浏览器登录会话');
        });

        return ApiResponse::success(['revoked' => true]);
    }

    private function revokeTokenSession(Request $request, string $publicId, AuditService $audit)
    {
        $tokenId = filter_var(substr($publicId, strlen('token_')), FILTER_VALIDATE_INT);
        if (! $tokenId) {
            abort(404);
        }
        $currentTokenId = $this->currentTokenId($request);
        if ($currentTokenId !== null && $currentTokenId === $tokenId) {
            return ApiResponse::error('CURRENT_SESSION_REVOKE_FORBIDDEN', '当前会话请使用退出登录操作', 422);
        }
        $token = $request->user()->tokens()->whereKey($tokenId)->firstOrFail();
        $before = [
            'id' => $publicId,
            'name' => $token->name,
            'last_used_at' => $token->last_used_at?->toISOString(),
            'created_at' => $token->created_at?->toISOString(),
        ];
        DB::transaction(function () use ($audit, $before, $token): void {
            $audit->record('account.session.revoke', 'personal_access_token', $token, $before, '撤销指定登录会话');
            $token->delete();
        });

        return ApiResponse::success(['revoked' => true]);
    }

    public function revokeOtherSessions(Request $request, AuditService $audit)
    {
        $currentTokenId = $this->currentTokenId($request);
        $currentSessionId = $this->currentBrowserSessionId($request);
        if ($currentTokenId === null && $currentSessionId === null) {
            return ApiResponse::error('SESSION_CONTEXT_INVALID', '当前登录上下文不支持会话管理', 422);
        }
        $user = $request->user();
        $revoked = DB::transaction(function () use ($audit, $currentSessionId, $currentTokenId, $user): int {
            $count = 0;
            if ($this->sessionTableExists()) {
                $browserSessions = $this->sessionConnection()->table($this->sessionTable())
                    ->where('user_id', $user->id);
                if ($currentSessionId !== null) {
                    $browserSessions->where('id', '!=', $currentSessionId);
                }
                $count += $browserSessions->delete();
            }
            $tokens = $user->tokens();
            if ($currentTokenId !== null) {
                $tokens->where('id', '!=', $currentTokenId);
            }
            $count += $tokens->delete();
            $audit->record('account.sessions.revoke_others', 'user', $user, null, "撤销其他登录会话 {$count} 个");
            return $count;
        });

        return ApiResponse::success(['revoked_count' => $revoked]);
    }

    private function profile($user): array
    {
        return [
            'id' => $user->id,
            'username' => $user->username,
            'email' => $user->email,
            'phone' => $user->phone,
            'email_verified_at' => $user->email_verified_at?->toISOString(),
            'phone_verified_at' => $user->phone_verified_at?->toISOString(),
            'avatar' => $user->avatar,
            'status' => $user->status,
            'referral_code' => $user->referral_code,
            'last_login_at' => $user->last_login_at?->toISOString(),
            'roles' => $user->roles->map(fn ($role) => ['code' => $role->code, 'name' => $role->name])->values(),
            'created_at' => $user->created_at?->toISOString(),
        ];
    }

    private function identity(?UserIdentityVerification $verification): ?array
    {
        if (! $verification) return null;
        return [
            'id' => $verification->id,
            'status' => $verification->status,
            'id_number_masked' => $verification->id_number_masked,
            'mobile_masked' => $verification->mobile_masked,
            'reject_reason' => $verification->reject_reason,
            'submitted_at' => $verification->submitted_at?->toISOString(),
            'reviewed_at' => $verification->reviewed_at?->toISOString(),
        ];
    }

    private function securityData(Request $request): array
    {
        $userId = $request->user()->id;
        $currentTokenId = $this->currentTokenId($request);
        $currentSessionId = $this->currentBrowserSessionId($request);
        $browserSessions = collect();
        if ($this->sessionTableExists()) {
            $browserSessions = $this->sessionConnection()->table($this->sessionTable())
                ->where('user_id', $userId)
                ->orderByDesc('last_activity')
                ->limit(20)
                ->get(['id', 'ip_address', 'user_agent', 'last_activity', 'created_at'])
                ->map(fn ($session) => [
                    'id' => $this->browserSessionPublicId($session->id),
                    'name' => $this->deviceName($session->user_agent),
                    'type' => 'browser',
                    'type_name' => '浏览器会话',
                    'device_name' => $this->deviceName($session->user_agent),
                    'ip_address' => $session->ip_address,
                    'user_agent' => $session->user_agent,
                    'is_current' => $currentSessionId !== null && hash_equals($currentSessionId, $session->id),
                    'last_used_at' => $this->timestampIso((int) $session->last_activity),
                    'last_activity_at' => $this->timestampIso((int) $session->last_activity),
                    'expires_at' => $this->timestampIso((int) $session->last_activity + ((int) config('session.lifetime', 120) * 60)),
                    'created_at' => $session->created_at
                        ? \Illuminate\Support\Carbon::parse($session->created_at)->toISOString()
                        : null,
                ]);
        }
        $tokenSessions = $request->user()->tokens()->orderByDesc('created_at')->limit(20)->get([
            'id', 'name', 'last_used_at', 'expires_at', 'created_at',
        ])->map(fn ($token) => [
            'id' => 'token_'.$token->id,
            'name' => $token->name,
            'type' => 'token',
            'type_name' => '兼容令牌会话',
            'device_name' => $token->name,
            'ip_address' => null,
            'user_agent' => null,
            'is_current' => $currentTokenId !== null && (int) $token->id === $currentTokenId,
            'last_used_at' => $token->last_used_at?->toISOString(),
            'last_activity_at' => $token->last_used_at?->toISOString(),
            'expires_at' => $token->expires_at?->toISOString(),
            'created_at' => $token->created_at?->toISOString(),
        ]);

        $user = $request->user();

        return [
            'contact_verification' => [
                'email_verified' => $user->email_verified_at !== null,
                'email_verified_at' => $user->email_verified_at?->toISOString(),
                'phone_verified' => $user->phone_verified_at !== null,
                'phone_verified_at' => $user->phone_verified_at?->toISOString(),
            ],
            'sessions' => $browserSessions->concat($tokenSessions)
                ->sortByDesc(fn (array $session) => $session['last_activity_at'] ?? $session['created_at'] ?? '')
                ->take(20)
                ->values(),
            'activities' => AuditLog::query()->where('operator_user_id', $userId)->orderByDesc('id')->limit(50)->get([
                'id', 'action', 'target_type', 'target_id', 'ip_address', 'remark', 'created_at',
            ]),
        ];
    }

    private function currentTokenId(Request $request): ?int
    {
        $token = $request->user()->currentAccessToken();
        return $token && method_exists($token, 'getKey') ? (int) $token->getKey() : null;
    }

    private function currentBrowserSessionId(Request $request): ?string
    {
        return $request->hasSession() && $request->session()->isStarted()
            ? $request->session()->getId()
            : null;
    }

    private function browserSessionPublicId(string $sessionId): string
    {
        return 'session_'.hash_hmac('sha256', $sessionId, (string) config('app.key'));
    }

    private function findOwnedBrowserSession(int $userId, string $publicId): ?object
    {
        if (! $this->sessionTableExists()) {
            return null;
        }

        return $this->sessionConnection()->table($this->sessionTable())
            ->where('user_id', $userId)
            ->orderByDesc('last_activity')
            ->limit(20)
            ->get(['id', 'user_agent', 'last_activity'])
            ->first(fn ($session): bool => hash_equals($this->browserSessionPublicId($session->id), $publicId));
    }

    private function sessionTable(): string
    {
        return (string) config('session.table', 'sessions');
    }

    private function sessionConnection(): Connection
    {
        return DB::connection(config('session.connection'));
    }

    private function sessionTableExists(): bool
    {
        return $this->sessionConnection()->getSchemaBuilder()->hasTable($this->sessionTable());
    }

    private function timestampIso(int $timestamp): string
    {
        return \Illuminate\Support\Carbon::createFromTimestamp($timestamp)->toISOString();
    }

    private function deviceName(?string $userAgent): string
    {
        $userAgent ??= '';
        $browser = str_contains($userAgent, 'Edg/') ? 'Edge'
            : (str_contains($userAgent, 'Chrome/') ? 'Chrome'
                : (str_contains($userAgent, 'Firefox/') ? 'Firefox'
                    : (str_contains($userAgent, 'Safari/') ? 'Safari' : '未知浏览器')));
        $system = str_contains($userAgent, 'Windows') ? 'Windows'
            : (str_contains($userAgent, 'Android') ? 'Android'
                : (str_contains($userAgent, 'iPhone') || str_contains($userAgent, 'iPad') ? 'iOS'
                    : (str_contains($userAgent, 'Mac') || str_contains($userAgent, 'macOS') ? 'macOS'
                        : (str_contains($userAgent, 'Linux') ? 'Linux' : '未知系统'))));

        return $browser.' · '.$system;
    }
}
