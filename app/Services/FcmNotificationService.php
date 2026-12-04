<?php

namespace App\Services;

use App\Jobs\SendFcmPushJob;
use App\Models\User;
use App\Notifications\ZtrackPushNotification;
use Illuminate\Support\Facades\Log;
use Kreait\Firebase\Messaging\CloudMessage;
use Kreait\Firebase\Messaging\Notification as FcmNotification;

class FcmNotificationService
{
    public function notifyUser(User $user, string $title, string $body, array $data = []): bool
    {
        try {
            $user->notify(new ZtrackPushNotification($title, $body, $data));
        } catch (\Throwable $e) {
            Log::warning('Database notification failed', [
                'user_id' => $user->id,
                'error' => $e->getMessage(),
            ]);
        }

        if (empty($user->fcm_token)) {
            return false;
        }

        SendFcmPushJob::dispatch($user->id, $title, $body, $data)->afterCommit();

        return true;
    }

    public function deliverFcmPush(User $user, string $title, string $body, array $data = []): bool
    {
        if (empty($user->fcm_token)) {
            return false;
        }

        $credentialsPath = config('services.firebase.credentials') ?? env('FIREBASE_CREDENTIALS');
        if (empty($credentialsPath) || !file_exists($credentialsPath)) {
            Log::info('FCM skipped (no Firebase credentials configured)', [
                'user_id' => $user->id,
                'title' => $title,
            ]);
            return false;
        }

        try {
            $messaging = app('firebase.messaging');
            $stringData = array_map(fn ($v) => is_scalar($v) ? (string) $v : json_encode($v), $data);

            $message = CloudMessage::withTarget('token', $user->fcm_token)
                ->withNotification(FcmNotification::create($title, $body))
                ->withData($stringData);

            $messaging->send($message);
            return true;
        } catch (\Throwable $e) {
            Log::warning('FCM send failed', [
                'user_id' => $user->id,
                'error' => $e->getMessage(),
            ]);
            return false;
        }
    }

    public function notifySubRole(string $subRole, string $title, string $body, array $data = []): int
    {
        $users = User::active()->bySubRole($subRole)->get(['id', 'fcm_token']);
        $count = 0;

        foreach ($users as $user) {
            $this->notifyUser($user, $title, $body, $data);
            $count++;
        }

        return $count;
    }

    public function notifySupervisors(string $subRole, string $title, string $body, array $data = []): int
    {
        $query = User::active()->bySubRole($subRole);
        if ($subRole !== 'manager') {
            $query->where('is_supervisor', true);
        }

        $supervisors = $query->get(['id', 'fcm_token']);
        $count = 0;

        foreach ($supervisors as $supervisor) {
            $this->notifyUser($supervisor, $title, $body, $data);
            $count++;
        }

        return $count;
    }

    public function notifyAdminsAndSuperAdmins(string $title, string $body, array $data = []): int
    {
        $admins = User::active()->whereIn('role', ['super_admin', 'admin'])->get(['id', 'fcm_token']);
        $count = 0;

        foreach ($admins as $admin) {
            $this->notifyUser($admin, $title, $body, $data);
            $count++;
        }

        return $count;
    }
}
