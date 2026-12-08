<?php

namespace App\Livewire\Modulo\Admin;

use App\Models\BancoGremial;
use App\Models\GuildTransaction;
use App\Models\WithdrawalRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Livewire\Attributes\Locked;
use Livewire\Component;

class BankLedgerCleanup extends Component
{
    private const CONFIRMATION_PHRASE = 'LIMPIAR REGISTROS BANCARIOS';

    #[Locked]
    public array $counts = [];

    #[Locked]
    public bool $showConfirmation = false;

    public string $confirmationText = '';

    public function mount(): void
    {
        $this->authorizeAdministrator();
        $this->refreshCounts();
    }

    public function beginCleanup(): void
    {
        $this->authorizeAdministrator();
        $this->resetErrorBag();
        $this->confirmationText = '';
        $this->refreshCounts();
        $this->showConfirmation = true;
    }

    public function cancelCleanup(): void
    {
        $this->authorizeAdministrator();
        $this->showConfirmation = false;
        $this->confirmationText = '';
        $this->resetErrorBag();
    }

    public function cleanup(): void
    {
        $this->authorizeAdministrator();

        if (! $this->showConfirmation || $this->confirmationText !== self::CONFIRMATION_PHRASE) {
            $this->addError('confirmationText', 'Escribe exactamente LIMPIAR REGISTROS BANCARIOS para confirmar.');

            return;
        }

        $result = DB::transaction(function (): array {
            $before = $this->currentCounts();

            if ($before !== $this->counts) {
                return ['state' => 'stale'];
            }

            if ($before['pending_withdrawals'] > 0) {
                return ['state' => 'pending'];
            }

            $deletedPersonalMovements = BancoGremial::query()->delete();
            $deletedGuildMovements = GuildTransaction::query()->delete();

            return [
                'state' => 'deleted',
                'before' => $before,
                'deleted_personal_movements' => $deletedPersonalMovements,
                'deleted_guild_movements' => $deletedGuildMovements,
            ];
        });

        if ($result['state'] !== 'deleted') {
            $this->showConfirmation = false;
            $this->confirmationText = '';
            $this->refreshCounts();

            $message = $result['state'] === 'pending'
                ? 'Hay solicitudes de retiro pendientes. Resuélvelas antes de limpiar los libros.'
                : 'Los datos cambiaron desde la vista previa. Revisa los nuevos totales y confirma nuevamente.';

            $this->dispatch('notify', ['message' => $message, 'type' => 'error']);

            return;
        }

        Log::warning('Admin cleared both financial ledgers.', [
            'admin_user_id' => auth()->id(),
            'counts_before' => $result['before'],
            'deleted_personal_movements' => $result['deleted_personal_movements'],
            'deleted_guild_movements' => $result['deleted_guild_movements'],
        ]);

        $this->showConfirmation = false;
        $this->confirmationText = '';
        $this->resetErrorBag();
        $this->refreshCounts();

        $this->dispatch('notify', [
            'message' => "Limpieza completada: {$result['deleted_personal_movements']} movimientos personales y {$result['deleted_guild_movements']} movimientos del gremio eliminados. Ambos saldos quedaron en cero.",
            'type' => 'success',
        ]);
    }

    public function render()
    {
        return view('livewire.modulo.admin.bank-ledger-cleanup');
    }

    private function refreshCounts(): void
    {
        $this->counts = $this->currentCounts();
    }

    private function currentCounts(): array
    {
        return [
            'personal_movements' => BancoGremial::count(),
            'personal_income_cents' => (int) round((float) BancoGremial::where('tipo', 'ingreso')->sum('monto') * 100),
            'personal_expense_cents' => (int) round((float) BancoGremial::where('tipo', 'egreso')->sum('monto') * 100),
            'personal_characters' => BancoGremial::distinct('personaje_id')->count('personaje_id'),
            'guild_initial_movements' => GuildTransaction::where('type', 'inicial')->count(),
            'guild_income_movements' => GuildTransaction::where('type', 'ingreso')->count(),
            'guild_expense_movements' => GuildTransaction::where('type', 'egreso')->count(),
            'guild_balance' => GuildTransaction::balance(),
            'pending_withdrawals' => WithdrawalRequest::where('status', 'pending')->count(),
            'approved_withdrawals' => WithdrawalRequest::where('status', 'approved')->count(),
            'rejected_withdrawals' => WithdrawalRequest::where('status', 'rejected')->count(),
        ];
    }

    private function authorizeAdministrator(): void
    {
        abort_unless(auth()->check() && auth()->user()->hasRole('Administrador'), 403);
    }
}
