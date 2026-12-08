<?php

namespace App\Services\Tasks;

use App\Models\PointTransaction;
use App\Models\Task;
use App\Models\TaskReport;
use App\Models\UserPoint;
use App\Services\Discord\NotificationService;
use DomainException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

class ReportService
{
    protected NotificationService $notificationService;

    public function __construct(NotificationService $notificationService)
    {
        $this->notificationService = $notificationService;
    }

    /**
     * Crear un reporte de tarea completada.
     *
     * @throws DomainException
     */
    public function createReport(int $taskId, string $discordUserId, ?string $evidence = null): TaskReport
    {
        return DB::transaction(function () use ($taskId, $discordUserId, $evidence) {
            $task = Task::query()
                ->whereKey($taskId)
                ->lockForUpdate()
                ->firstOrFail();

            if (! $task->active) {
                throw new DomainException('La tarea no está activa.');
            }

            if (! $task->repeatable) {
                $approved = TaskReport::query()
                    ->where('task_id', $taskId)
                    ->where('discord_user_id', $discordUserId)
                    ->where('status', 'approved')
                    ->exists();

                if ($approved) {
                    throw new DomainException('Ya completaste esta tarea anteriormente.');
                }

                $pending = TaskReport::query()
                    ->where('task_id', $taskId)
                    ->where('discord_user_id', $discordUserId)
                    ->where('status', 'pending')
                    ->exists();

                if ($pending) {
                    throw new DomainException('Ya tienes un reporte pendiente para esta tarea.');
                }
            }

            return TaskReport::create([
                'task_id' => $taskId,
                'discord_user_id' => $discordUserId,
                'evidence' => $evidence,
                'status' => 'pending',
                'submitted_at' => now(),
            ]);
        });
    }

    /**
     * Listar reportes pendientes.
     */
    public function listPending(): Collection
    {
        return TaskReport::with(['task', 'personaje'])
            ->where('status', 'pending')
            ->orderBy('submitted_at', 'asc')
            ->get();
    }

    /**
     * Listar todos los reportes (con filtros opcionales).
     */
    public function listAll(?string $status = null): Collection
    {
        $query = TaskReport::with('task');
        if ($status) {
            $query->where('status', $status);
        }

        return $query->orderBy('submitted_at', 'desc')->get();
    }

    /**
     * Aprobar un reporte.
     *
     * @throws DomainException
     */
    public function approve(int $reportId, string $reviewerDiscordId, ?string $notes = null): TaskReport
    {
        $report = DB::transaction(function () use ($reportId, $reviewerDiscordId, $notes) {
            $report = TaskReport::query()
                ->whereKey($reportId)
                ->lockForUpdate()
                ->firstOrFail();
            $task = Task::query()
                ->whereKey($report->task_id)
                ->lockForUpdate()
                ->firstOrFail();
            $report->setRelation('task', $task);

            if ($report->status !== 'pending') {
                throw new DomainException('El reporte ya fue procesado.');
            }

            if (! $task->repeatable) {
                $alreadyApproved = TaskReport::query()
                    ->where('task_id', $task->id)
                    ->where('discord_user_id', $report->discord_user_id)
                    ->where('status', 'approved')
                    ->whereKeyNot($report->id)
                    ->exists();

                if ($alreadyApproved) {
                    throw new DomainException('Ya se aprobó otro reporte para esta tarea.');
                }
            }

            // Actualizar reporte
            $report->update([
                'status' => 'approved',
                'reviewed_by_discord_id' => $reviewerDiscordId,
                'reviewed_at' => now(),
                'notes' => $notes,
            ]);

            // Sumar puntos
            $points = $task->points;
            DB::table('user_points')->insertOrIgnore([
                'discord_user_id' => $report->discord_user_id,
                'total_points' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $userPoint = UserPoint::query()
                ->where('discord_user_id', $report->discord_user_id)
                ->lockForUpdate()
                ->firstOrFail();
            $userPoint->increment('total_points', $points);

            // Registrar transacción
            PointTransaction::create([
                'discord_user_id' => $report->discord_user_id,
                'amount' => $points,
                'reason' => "Tarea completada: {$task->name}",
                'performed_by_discord_id' => $reviewerDiscordId,
            ]);

            return $report;
        });

        $this->notificationService->sendDirectMessage(
            $report->discord_user_id,
            "✅ **¡Tarea Aprobada!**\nHas recibido **{$report->task->points} puntos** por completar la tarea **{$report->task->name}**."
        );

        return $report;
    }

    /**
     * Rechazar un reporte.
     *
     * @throws DomainException
     */
    public function reject(int $reportId, string $reviewerDiscordId, string $reason): TaskReport
    {
        $report = DB::transaction(function () use ($reportId, $reviewerDiscordId, $reason) {
            $report = TaskReport::query()
                ->whereKey($reportId)
                ->lockForUpdate()
                ->firstOrFail();
            Task::query()
                ->whereKey($report->task_id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($report->status !== 'pending') {
                throw new DomainException('El reporte ya fue procesado.');
            }

            $report->update([
                'status' => 'rejected',
                'reviewed_by_discord_id' => $reviewerDiscordId,
                'reviewed_at' => now(),
                'notes' => $reason,
            ]);

            return $report;
        });

        $this->notificationService->sendDirectMessage(
            $report->discord_user_id,
            "❌ **Tarea Rechazada**\nMotivo: {$reason}"
        );

        return $report;
    }

    /**
     * Obtener un reporte por ID.
     */
    public function find(int $reportId): TaskReport
    {
        return TaskReport::with('task')->findOrFail($reportId);
    }
}
