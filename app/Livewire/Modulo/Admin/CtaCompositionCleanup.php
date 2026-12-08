<?php

namespace App\Livewire\Modulo\Admin;

use App\Models\Activity;
use App\Models\Composition;
use App\Models\CompositionWeapon;
use App\Models\Cta;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Livewire\Attributes\Locked;
use Livewire\Component;

class CtaCompositionCleanup extends Component
{
    private const CONFIRMATION_PHRASE = 'BORRAR TODO';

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
            $this->addError('confirmationText', 'Escribe exactamente BORRAR TODO para confirmar la limpieza.');

            return;
        }

        $deleted = DB::transaction(function (): array {
            $before = $this->currentCounts();

            if ($before !== $this->counts) {
                return ['stale' => true];
            }

            $deletedCtas = Cta::query()->delete();
            $deletedCompositions = Composition::query()->delete();

            return [
                'stale' => false,
                ...$before,
                'deleted_ctas' => $deletedCtas,
                'deleted_compositions' => $deletedCompositions,
            ];
        });

        if ($deleted['stale']) {
            $this->showConfirmation = false;
            $this->confirmationText = '';
            $this->refreshCounts();
            $this->dispatch('notify', [
                'message' => 'Los registros cambiaron desde la vista previa. Revisa los nuevos totales y confirma nuevamente.',
                'type' => 'error',
            ]);

            return;
        }

        Log::warning('Admin performed a full CTA and composition cleanup.', [
            'admin_user_id' => auth()->id(),
            'deleted_counts' => $deleted,
        ]);

        $this->showConfirmation = false;
        $this->confirmationText = '';
        $this->resetErrorBag();
        $this->refreshCounts();

        $this->dispatch('notify', [
            'message' => "Limpieza completada: {$deleted['deleted_ctas']} CTAs y {$deleted['deleted_compositions']} composiciones eliminadas.",
            'type' => 'success',
        ]);
    }

    public function render()
    {
        return view('livewire.modulo.admin.cta-composition-cleanup');
    }

    private function refreshCounts(): void
    {
        $this->counts = $this->currentCounts();
    }

    private function currentCounts(): array
    {
        return [
            'ctas' => Cta::count(),
            'participants' => DB::table('cta_participants')->count(),
            'compositions' => Composition::count(),
            'active_weapons' => CompositionWeapon::where('active', true)->count(),
            'inactive_weapons' => CompositionWeapon::where('active', false)->count(),
            'linked_activities' => Activity::whereNotNull('cta_id')->count(),
            'ctas_with_discord_references' => Cta::where(function ($query): void {
                $query->whereNotNull('discord_message_id')
                    ->orWhereNotNull('discord_channel_id')
                    ->orWhereNotNull('discord_event_id')
                    ->orWhereNotNull('discord_voice_channel_id')
                    ->orWhereNotNull('discord_role_id');
            })->count(),
        ];
    }

    private function authorizeAdministrator(): void
    {
        abort_unless(auth()->check() && auth()->user()->hasRole('Administrador'), 403);
    }
}
