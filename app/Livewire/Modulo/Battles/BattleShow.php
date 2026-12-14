<?php

namespace App\Livewire\Modulo\Battles;

use App\Livewire\Modulo\Battles\Concerns\RequestsReequipments;
use App\Models\Battle;
use App\Models\KillEvent;
use App\Services\Battles\LinhirLossesService;
use Illuminate\Support\Facades\DB;
use Livewire\Component;

class BattleShow extends Component
{
    use RequestsReequipments;

    public $battleId;

    public $battle;

    public $participants;

    public $killEvents;

    public $linhirLosses = []; // Propiedad correcta

    public array $linhirTotals = [];

    public $topKills = null;

    public $topHeals = null;

    public $topDamage = null;

    public $topKillFame = null;

    public $guildFilter = 'all';

    protected $queryString = [
        'guildFilter' => ['except' => 'all'],
    ];

    public function mount($id)
    {
        $this->battleId = $id;
        $this->loadData();
    }

    public function updatedGuildFilter()
    {
        $this->loadData();
    }

    public function loadData()
    {
        $this->battle = Battle::with(['participants.guild', 'participants.alliance'])
            ->findOrFail($this->battleId);

        $participantsQuery = $this->battle->participants()
            ->with(['guild', 'alliance']);

        if ($this->guildFilter !== 'all') {
            $participantsQuery->where('guild_id', $this->guildFilter);
        }

        $this->participants = $participantsQuery->orderBy('kills', 'desc')->get();

        // TOPs
        $this->topKills = $this->participants->sortByDesc('kills')->first();
        $this->topHeals = $this->participants->sortByDesc('support_healing_done')->first();
        $this->topDamage = $this->participants->sortByDesc('damage_done')->first();

        $this->topKillFame = KillEvent::where('battle_id', $this->battleId)
            ->orderBy('killer_kill_fame', 'desc')
            ->first();

        $this->killEvents = KillEvent::where('battle_id', $this->battleId)
            ->with(['killerEquipment.item', 'victimEquipment.item'])
            ->orderBy('timestamp', 'asc')
            ->get();

        // Equipo perdido por miembros de Linhir (lógica compartida con el reporte multi).
        $this->refreshLinhirLosses();
    }

    protected function refreshLinhirLosses(): void
    {
        $losses = app(LinhirLossesService::class)->forBattles([(int) $this->battleId]);

        $this->linhirLosses = $losses['players'];
        $this->linhirTotals = $losses['totals'];

        $this->decorateLinhirLosses();
    }

    public function render()
    {
        // Alianzas (todas)
        $alliances = $this->battle->participants()
            ->whereNotNull('alliance_id')
            ->select('alliance_id')
            ->with('alliance')
            ->groupBy('alliance_id')
            ->orderBy('alliance_id')
            ->get()
            ->pluck('alliance')
            ->filter();

        // Gremios (todos)
        $guilds = $this->battle->participants()
            ->whereNotNull('guild_id')
            ->select('guild_id')
            ->with('guild')
            ->groupBy('guild_id')
            ->orderBy('guild_id')
            ->get()
            ->pluck('guild')
            ->filter();

        // Estadísticas por gremio
        $guildStats = $this->battle->participants()
            ->select('guild_id', DB::raw('SUM(kills) as total_kills'), DB::raw('SUM(deaths) as total_deaths'), DB::raw('AVG(average_item_power) as avg_ip'))
            ->whereNotNull('guild_id')
            ->groupBy('guild_id')
            ->with('guild')
            ->orderBy('total_kills', 'desc')
            ->get();

        return view('livewire.modulo.battles.battle-show', [
            'battle' => $this->battle,
            'participants' => $this->participants,
            'alliances' => $alliances,
            'guilds' => $guilds,
            'guildStats' => $guildStats,
            'topKills' => $this->topKills,
            'topHeals' => $this->topHeals,
            'topDamage' => $this->topDamage,
            'topKillFame' => $this->topKillFame,
            'killEvents' => $this->killEvents,
            'linhirLosses' => $this->linhirLosses, // 👈 Pasamos la nueva variable a la vista
            'guildFilter' => $this->guildFilter,
        ]);
    }
}
