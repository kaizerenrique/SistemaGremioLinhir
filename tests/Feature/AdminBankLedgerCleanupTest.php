<?php

namespace Tests\Feature;

use App\Livewire\Modulo\Admin\BankLedgerCleanup;
use App\Models\Activity;
use App\Models\BancoGremial;
use App\Models\GuildTransaction;
use App\Models\Personaje;
use App\Models\Role;
use App\Models\User;
use App\Models\WithdrawalRequest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class AdminBankLedgerCleanupTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_administrators_can_open_the_bank_cleanup_component(): void
    {
        $user = User::factory()->create(['email_verified_at' => now()]);

        Livewire::test(BankLedgerCleanup::class)
            ->assertForbidden();

        $this->actingAs($user)
            ->get(route('admin.configuraciones'))
            ->assertForbidden();
    }

    public function test_administrator_configuration_page_displays_the_bank_cleanup(): void
    {
        $admin = $this->createAdministrator();

        $this->actingAs($admin)
            ->get(route('admin.configuraciones'))
            ->assertOk()
            ->assertSee('Limpieza de libros bancarios');
    }

    public function test_cleanup_requires_the_exact_confirmation_phrase(): void
    {
        $admin = $this->createAdministrator();
        $movement = $this->createPersonalMovement();
        $this->actingAs($admin);

        Livewire::test(BankLedgerCleanup::class)
            ->call('beginCleanup')
            ->set('confirmationText', 'LIMPIAR')
            ->call('cleanup')
            ->assertHasErrors('confirmationText');

        $this->assertDatabaseHas('banco_gremials', ['id' => $movement->id]);
    }

    public function test_cleanup_aborts_if_ledger_changes_after_preview(): void
    {
        $admin = $this->createAdministrator();
        $this->actingAs($admin);

        $component = Livewire::test(BankLedgerCleanup::class)
            ->call('beginCleanup');

        $movement = $this->createPersonalMovement();

        $component
            ->set('confirmationText', 'LIMPIAR REGISTROS BANCARIOS')
            ->call('cleanup')
            ->assertSet('showConfirmation', false)
            ->assertDispatched('notify');

        $this->assertDatabaseHas('banco_gremials', ['id' => $movement->id]);
    }

    public function test_cleanup_is_blocked_while_withdrawal_requests_are_pending(): void
    {
        $admin = $this->createAdministrator();
        $personaje = $this->createPersonaje();
        $movement = BancoGremial::create([
            'personaje_id' => $personaje->id,
            'tipo' => 'ingreso',
            'monto' => 1000,
            'concepto' => 'Deposit',
        ]);
        $request = WithdrawalRequest::create([
            'personaje_id' => $personaje->id,
            'discord_user_id' => 'discord-member',
            'user_name' => 'Member',
            'amount' => 500,
            'status' => 'pending',
        ]);
        $guildMovement = $this->createGuildMovement();
        $this->actingAs($admin);

        Livewire::test(BankLedgerCleanup::class)
            ->call('beginCleanup')
            ->set('confirmationText', 'LIMPIAR REGISTROS BANCARIOS')
            ->call('cleanup')
            ->assertSet('showConfirmation', false)
            ->assertDispatched('notify');

        $this->assertDatabaseHas('banco_gremials', ['id' => $movement->id]);
        $this->assertDatabaseHas('guild_transactions', ['id' => $guildMovement->id]);
        $this->assertDatabaseHas('withdrawal_requests', [
            'id' => $request->id,
            'status' => 'pending',
        ]);
    }

    public function test_cleanup_deletes_both_ledgers_resets_balances_and_preserves_audit_records(): void
    {
        $admin = $this->createAdministrator();
        $personaje = $this->createPersonaje();
        $personalIncome = BancoGremial::create([
            'personaje_id' => $personaje->id,
            'tipo' => 'ingreso',
            'monto' => 5000,
            'concepto' => 'Activity share',
        ]);
        $personalExpense = BancoGremial::create([
            'personaje_id' => $personaje->id,
            'tipo' => 'egreso',
            'monto' => 1000,
            'concepto' => 'Approved withdrawal',
        ]);
        $approvedRequest = WithdrawalRequest::create([
            'personaje_id' => $personaje->id,
            'discord_user_id' => 'discord-member',
            'user_name' => 'Member',
            'amount' => 1000,
            'status' => 'approved',
            'banco_gremial_id' => $personalExpense->id,
        ]);
        GuildTransaction::create([
            'type' => 'inicial',
            'amount' => 10000,
            'reason' => 'Opening balance',
            'performed_by_discord_id' => 'discord-admin',
            'performed_by_name' => 'Admin',
        ]);
        GuildTransaction::create([
            'type' => 'ingreso',
            'amount' => 2000,
            'reason' => 'Tax income',
            'performed_by_discord_id' => 'discord-admin',
            'performed_by_name' => 'Admin',
        ]);
        GuildTransaction::create([
            'type' => 'egreso',
            'amount' => 1000,
            'reason' => 'Guild expense',
            'performed_by_discord_id' => 'discord-admin',
            'performed_by_name' => 'Admin',
        ]);
        $activity = Activity::create([
            'name' => 'Activity retained',
            'start_time' => now()->subHours(2),
            'end_time' => now()->subHour(),
            'registered_by_discord_id' => 'discord-admin',
            'registered_by_name' => 'Admin',
        ]);
        $this->actingAs($admin);

        Livewire::test(BankLedgerCleanup::class)
            ->call('beginCleanup')
            ->set('confirmationText', 'LIMPIAR REGISTROS BANCARIOS')
            ->call('cleanup')
            ->assertSet('showConfirmation', false)
            ->assertDispatched('notify');

        $this->assertDatabaseCount('banco_gremials', 0);
        $this->assertDatabaseCount('guild_transactions', 0);
        $this->assertSame(0, $personaje->fresh()->saldoActual());
        $this->assertSame(0, GuildTransaction::balance());
        $this->assertDatabaseHas('withdrawal_requests', [
            'id' => $approvedRequest->id,
            'status' => 'approved',
            'banco_gremial_id' => null,
        ]);
        $this->assertDatabaseHas('activities', ['id' => $activity->id]);
    }

    private function createAdministrator(): User
    {
        $role = Role::create([
            'name' => 'Administrador',
            'guard_name' => 'web',
        ]);
        $admin = User::factory()->create(['email_verified_at' => now()]);
        $admin->assignRole($role);

        return $admin;
    }

    private function createPersonaje(): Personaje
    {
        return Personaje::create([
            'Name' => 'Bank Member',
            'Id_albion' => 'albion-bank-member',
            'discord_user_id' => 'discord-member',
        ]);
    }

    private function createPersonalMovement(): BancoGremial
    {
        $personaje = $this->createPersonaje();

        return BancoGremial::create([
            'personaje_id' => $personaje->id,
            'tipo' => 'ingreso',
            'monto' => 1000,
            'concepto' => 'Deposit',
        ]);
    }

    private function createGuildMovement(): GuildTransaction
    {
        return GuildTransaction::create([
            'type' => 'ingreso',
            'amount' => 1000,
            'reason' => 'Guild income',
            'performed_by_discord_id' => 'discord-admin',
            'performed_by_name' => 'Admin',
        ]);
    }
}
