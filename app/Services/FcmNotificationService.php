<?php

namespace App\Services;

use App\Jobs\SendFcmPushJob;
use App\Models\CustomerComplaint;
use App\Models\Lead;
use App\Models\Project;
use App\Models\User;
use App\Notifications\ZtrackPushNotification;
use App\Support\CircuitBreaker;
use Illuminate\Support\Facades\Log;
use Kreait\Firebase\Exception\Messaging\InvalidArgument;
use Kreait\Firebase\Exception\Messaging\InvalidMessage;
use Kreait\Firebase\Exception\Messaging\NotFound;
use Kreait\Firebase\Messaging\AndroidConfig;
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

        $stringData = array_map(fn ($v) => is_scalar($v) ? (string) $v : json_encode($v), $data);

        $message = CloudMessage::withTarget('token', $user->fcm_token)
            ->withNotification(FcmNotification::create($title, $body))
            ->withData($stringData)
            ->withAndroidConfig(AndroidConfig::fromArray([
                'priority' => 'high',
                'notification' => [
                    'channel_id' => 'ztrack_assignments',
                    'sound' => 'default',
                ],
            ]));

        // Exponential backoff + circuit breaker: if FCM is down, queued pushes fail fast
        // instead of tying up queue workers on 4s timeouts. Only transport/5xx errors are retried.
        return CircuitBreaker::call('fcm', function () use ($message, $user) {
            try {
                app('firebase.messaging')->send($message);
            } catch (NotFound|InvalidMessage|InvalidArgument $e) {
                Log::info('FCM token rejected (stale or invalid); skipping retry', [
                    'user_id' => $user->id,
                    'error' => $e->getMessage(),
                ]);

                return false;
            }

            return true;
        }, function (\Throwable $e) use ($user) {
            Log::warning('FCM send failed', [
                'user_id' => $user->id,
                'error' => $e->getMessage(),
            ]);

            return false;
        });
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

    public function notifySalesExecutiveAssigned(User $assignee, Lead $lead): bool
    {
        $consumerName = $lead->consumer_name ?: 'Customer';
        $capacityKw = ($lead->capacity_kw !== null && $lead->capacity_kw !== '') ? $lead->capacity_kw : '0';
        $pincode = $lead->pincode ?: 'N/A';
        $visitDate = $lead->scheduled_visit_date ? $lead->scheduled_visit_date->toDateString() : 'TBD';
        $visitTime = !empty($lead->scheduled_visit_time) ? ' ' . trim((string) $lead->scheduled_visit_time) : '';

        return $this->notifyUser(
            $assignee,
            'New Site Visit Assigned',
            "Client: {$consumerName} ({$capacityKw} kW) • Pincode {$pincode} • Visit: {$visitDate}{$visitTime}",
            [
                'type' => 'assignment',
                'role' => 'sales_executive',
                'record_id' => (string) $lead->id,
                'lead_id' => $lead->id,
                'reference_no' => $lead->reference_no,
                'sub_role' => 'sales_executive',
            ]
        );
    }

    public function notifyInstallerAssigned(User $assignee, Project $project): bool
    {
        $lead = $project->relationLoaded('lead') ? $project->lead : $project->lead()->first();
        $consumerName = $lead?->consumer_name ?: 'Customer';
        $capacityKw = ($lead?->capacity_kw !== null && $lead?->capacity_kw !== '') ? $lead->capacity_kw : '0';
        $pincode = $lead?->pincode ?: 'N/A';

        return $this->notifyUser(
            $assignee,
            'New Installation Project Assigned',
            "Project {$project->project_code} • {$consumerName} ({$capacityKw} kW) • Pincode {$pincode}",
            [
                'type' => 'assignment',
                'role' => 'installer',
                'record_id' => (string) $project->id,
                'project_id' => $project->id,
                'project_code' => $project->project_code,
                'sub_role' => 'installer',
            ]
        );
    }

    public function notifyDocumentatorAssigned(User $assignee, Project $project): bool
    {
        $lead = $project->relationLoaded('lead') ? $project->lead : $project->lead()->first();
        $consumerName = $lead?->consumer_name ?: 'Customer';

        return $this->notifyUser(
            $assignee,
            'New Documentation Packet Assigned',
            "Project {$project->project_code} • {$consumerName} is ready for compliance PDF verification.",
            [
                'type' => 'assignment',
                'role' => 'documentator',
                'record_id' => (string) $project->id,
                'project_id' => $project->id,
                'project_code' => $project->project_code,
                'sub_role' => 'documentator',
            ]
        );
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

    public function notifyComplaintReceived(CustomerComplaint $complaint): int
    {
        $recipients = User::active()
            ->where(function ($q) {
                $q->whereIn('role', ['super_admin', 'admin'])
                    ->orWhere(fn ($mq) => $mq->where('role', 'employee')->where('sub_role', 'manager'));
            })
            ->get(['id', 'fcm_token'])
            ->unique('id');

        $title = "New Customer Complaint: {$complaint->complaint_code}";
        $body = "{$complaint->consumer_name} ({$complaint->phone}) • {$complaint->categoryLabel()} • PIN {$complaint->pincode}";
        $payload = [
            'type' => 'customer_complaint',
            'complaint_id' => $complaint->id,
            'complaint_code' => $complaint->complaint_code,
            'category' => $complaint->category,
            'phone' => $complaint->phone,
        ];

        $count = 0;
        foreach ($recipients as $user) {
            $this->notifyUser($user, $title, $body, $payload);
            $count++;
        }

        return $count;
    }

    public function notifyComplaintInstallerAssigned(User $installer, CustomerComplaint $complaint): bool
    {
        $title = "Repair Ticket Assigned: {$complaint->complaint_code}";
        $body = "{$complaint->consumer_name} ({$complaint->phone}) • {$complaint->categoryLabel()} • PIN {$complaint->pincode}";

        return $this->notifyUser($installer, $title, $body, [
            'type' => 'complaint_repair_assignment',
            'role' => 'installer',
            'sub_role' => 'installer',
            'complaint_id' => $complaint->id,
            'complaint_code' => $complaint->complaint_code,
        ]);
    }

    public function notifyComplaintCompleted(CustomerComplaint $complaint, User $installer): int
    {
        $recipients = User::active()
            ->where(function ($q) {
                $q->whereIn('role', ['super_admin', 'admin'])
                    ->orWhere(fn ($mq) => $mq->where('role', 'employee')->where('sub_role', 'manager'));
            })
            ->get(['id', 'fcm_token'])
            ->unique('id');

        $title = "Repair Completed: {$complaint->complaint_code}";
        $body = "{$installer->name} completed on-site repair for {$complaint->consumer_name} ({$complaint->phone}).";
        $payload = [
            'type' => 'complaint_repair_completed',
            'complaint_id' => $complaint->id,
            'complaint_code' => $complaint->complaint_code,
            'installer_id' => $installer->id,
        ];

        $count = 0;
        foreach ($recipients as $user) {
            $this->notifyUser($user, $title, $body, $payload);
            $count++;
        }

        return $count;
    }
}
