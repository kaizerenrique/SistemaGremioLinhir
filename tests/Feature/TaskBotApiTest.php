<?php

namespace Tests\Feature;

use App\Models\AuthProvider;
use App\Models\PointTransaction;
use App\Models\Task;
use App\Models\TaskReport;
use App\Models\User;
use App\Models\UserPoint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class TaskBotApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_task_routes_enforce_token_abilities_and_task_permission(): void
    {
        $user = User::factory()->create();
        $activeTask = Task::create([
            'name' => 'Active task',
            'points' => 10,
            'active' => true,
        ]);
        Task::create([
            'name' => 'Inactive task',
            'points' => 10,
            'active' => false,
        ]);

        Sanctum::actingAs($user, ['read']);

        $this->getJson('/api/bot/tasks')
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.id', $activeTask->id);

        $payload = ['name' => 'New task', 'points' => 20, 'repeatable' => false];
        $this->postJson('/api/bot/tasks', $payload)->assertForbidden();

        Sanctum::actingAs($user, ['read', 'write']);
        $this->postJson('/api/bot/tasks', $payload)->assertForbidden();

        $this->grantPermission($user, 'manage_tasks');

        $response = $this->postJson('/api/bot/tasks', $payload)->assertCreated();
        $createdTask = Task::where('name', 'New task')->firstOrFail();

        $response
            ->assertJsonPath('id', $createdTask->id)
            ->assertJsonPath('task.id', $createdTask->id);

        $this->putJson("/api/bot/tasks/{$createdTask->id}", ['name' => 'Updated task'])
            ->assertOk()
            ->assertJsonPath('task.name', 'Updated task');

        $this->deleteJson("/api/bot/tasks/{$createdTask->id}")
            ->assertOk();

        $this->assertDatabaseHas('tasks', [
            'id' => $createdTask->id,
            'active' => false,
        ]);
    }

    public function test_non_repeatable_tasks_reject_duplicate_pending_reports(): void
    {
        Sanctum::actingAs(User::factory()->create(), ['read', 'write']);
        $task = Task::create([
            'name' => 'One-time task',
            'points' => 25,
            'repeatable' => false,
            'active' => true,
        ]);
        $payload = [
            'task_id' => $task->id,
            'discord_user_id' => 'discord-member',
            'evidence' => 'Proof',
        ];

        $this->postJson('/api/bot/reports', $payload)
            ->assertCreated()
            ->assertJsonPath('report_id', 1);

        $this->postJson('/api/bot/reports', $payload)
            ->assertStatus(409)
            ->assertJsonPath('message', 'Ya tienes un reporte pendiente para esta tarea.');

        $this->assertDatabaseCount('task_reports', 1);
    }

    public function test_a_non_repeatable_report_can_award_points_only_once(): void
    {
        $reviewer = User::factory()->create();
        $this->grantPermission($reviewer, 'review_reports');
        $this->linkDiscordAccount($reviewer, 'discord-reviewer');
        Sanctum::actingAs($reviewer, ['read', 'write']);

        $task = Task::create([
            'name' => 'One-time task',
            'points' => 25,
            'repeatable' => false,
            'active' => true,
        ]);
        $firstReport = TaskReport::create([
            'task_id' => $task->id,
            'discord_user_id' => 'discord-member',
            'status' => 'pending',
        ]);
        $secondReport = TaskReport::create([
            'task_id' => $task->id,
            'discord_user_id' => 'discord-member',
            'status' => 'pending',
        ]);

        $this->getJson('/api/bot/reports/pending')
            ->assertOk()
            ->assertJsonCount(2)
            ->assertJsonPath('0.personaje_name', 'discord-member');

        $this->putJson("/api/bot/reports/{$firstReport->id}/approve", [
            'reviewer_discord_id' => 'discord-reviewer',
        ])->assertOk();

        $this->putJson("/api/bot/reports/{$secondReport->id}/approve", [
            'reviewer_discord_id' => 'discord-reviewer',
        ])->assertStatus(409);

        $this->assertDatabaseHas('user_points', [
            'discord_user_id' => 'discord-member',
            'total_points' => 25,
        ]);
        $this->assertDatabaseCount('point_transactions', 1);
    }

    public function test_point_mutations_require_manage_points_and_keep_balance_with_ledger(): void
    {
        $officer = User::factory()->create();
        $this->grantPermission($officer, 'review_reports');
        $this->linkDiscordAccount($officer, 'discord-officer');
        Sanctum::actingAs($officer, ['read', 'write']);

        $payload = [
            'discord_user_id' => 'discord-member',
            'amount' => 100,
            'reason' => 'Task reward',
            'performed_by_discord_id' => 'discord-officer',
        ];

        $this->postJson('/api/bot/points/add', $payload)->assertForbidden();

        $this->grantPermission($officer, 'manage_points');
        $this->postJson('/api/bot/points/add', $payload)->assertOk();

        $spendPayload = array_merge($payload, [
            'amount' => 60,
            'reason' => 'Reward redemption',
        ]);
        $this->postJson('/api/bot/points/spend', $spendPayload)->assertOk();
        $this->postJson('/api/bot/points/spend', $spendPayload)->assertStatus(409);

        $this->assertSame(
            40,
            UserPoint::where('discord_user_id', 'discord-member')->value('total_points')
        );
        $this->assertSame(
            40,
            PointTransaction::where('discord_user_id', 'discord-member')->sum('amount')
        );

        $this->getJson('/api/bot/ranking?limit=1')
            ->assertOk()
            ->assertJsonPath('0.total_points', 40);

        $this->getJson('/api/bot/points/discord-member')
            ->assertOk()
            ->assertJsonPath('total_points', 40);

        $this->getJson('/api/bot/points/history/discord-member?limit=25')
            ->assertOk()
            ->assertJsonCount(2)
            ->assertJsonFragment(['amount' => -60]);
    }

    private function grantPermission(User $user, string $permission): void
    {
        $permission = Permission::findOrCreate($permission, 'web');
        $user->givePermissionTo($permission);
    }

    private function linkDiscordAccount(User $user, string $discordUserId): void
    {
        AuthProvider::create([
            'user_id' => $user->id,
            'provider' => 'discord',
            'nickname' => 'Test Officer',
            'avatar' => '',
            'provider_id' => $discordUserId,
            'token' => '',
            'login_at' => now(),
        ]);
    }
}
