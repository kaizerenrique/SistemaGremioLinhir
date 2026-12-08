<div class="space-y-6">
    <section class="rounded-lg border border-base-300 bg-base-200 p-6 shadow-sm">
        <div class="flex flex-col gap-3">
            <div>
                <h3 class="text-lg font-bold text-error">Limpieza de CTAs y composiciones</h3>
                <p class="mt-2 text-sm text-content-light/70">
                    Esta operación elimina permanentemente todas las CTAs, sus participantes, las composiciones y sus armas.
                    No elimina las actividades financieras; las que estén ligadas a una CTA quedarán desvinculadas.
                </p>
            </div>

            <dl class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3">
                <div class="rounded border border-base-300 bg-base-300 p-3">
                    <dt class="text-sm text-content-light/70">CTAs</dt>
                    <dd class="text-xl font-semibold">{{ number_format($counts['ctas'] ?? 0) }}</dd>
                </div>
                <div class="rounded border border-base-300 bg-base-300 p-3">
                    <dt class="text-sm text-content-light/70">Participantes de CTAs</dt>
                    <dd class="text-xl font-semibold">{{ number_format($counts['participants'] ?? 0) }}</dd>
                </div>
                <div class="rounded border border-base-300 bg-base-300 p-3">
                    <dt class="text-sm text-content-light/70">Composiciones</dt>
                    <dd class="text-xl font-semibold">{{ number_format($counts['compositions'] ?? 0) }}</dd>
                </div>
                <div class="rounded border border-base-300 bg-base-300 p-3">
                    <dt class="text-sm text-content-light/70">Armas activas / inactivas</dt>
                    <dd class="text-xl font-semibold">
                        {{ number_format($counts['active_weapons'] ?? 0) }} /
                        {{ number_format($counts['inactive_weapons'] ?? 0) }}
                    </dd>
                </div>
                <div class="rounded border border-base-300 bg-base-300 p-3">
                    <dt class="text-sm text-content-light/70">Actividades que quedarán desvinculadas</dt>
                    <dd class="text-xl font-semibold">{{ number_format($counts['linked_activities'] ?? 0) }}</dd>
                </div>
                <div class="rounded border border-base-300 bg-base-300 p-3">
                    <dt class="text-sm text-content-light/70">CTAs con referencias de Discord</dt>
                    <dd class="text-xl font-semibold">{{ number_format($counts['ctas_with_discord_references'] ?? 0) }}</dd>
                </div>
            </dl>

            <div class="rounded-md border border-warning/40 bg-warning/10 p-4 text-sm text-content-light">
                <p class="font-semibold text-warning">Acción irreversible</p>
                <p class="mt-1">
                    Los mensajes y eventos ya creados en Discord no se borran desde esta página.
                    Los recordatorios que ya estén ejecutándose podrían completar su envío.
                    Realiza esta limpieza cuando no haya recordatorios en curso.
                </p>
            </div>

            <div>
                <button
                    type="button"
                    wire:click="beginCleanup"
                    class="rounded-md bg-error px-4 py-2 font-semibold text-white transition hover:bg-error/80"
                >
                    Revisar y limpiar todos los registros
                </button>
            </div>
        </div>
    </section>

    @if ($showConfirmation)
        <div
            class="fixed inset-0 z-50 flex items-center justify-center bg-black/70 p-4"
            role="dialog"
            aria-modal="true"
            aria-labelledby="cleanup-confirmation-title"
        >
            <div class="w-full max-w-xl space-y-4 rounded-lg border border-error/50 bg-base-200 p-6 shadow-xl">
                <div>
                    <h3 id="cleanup-confirmation-title" class="text-lg font-bold text-error">
                        Confirma la eliminación permanente
                    </h3>
                    <p class="mt-2 text-sm text-content-light/80">
                        Se eliminarán {{ number_format($counts['ctas'] ?? 0) }} CTAs,
                        {{ number_format($counts['participants'] ?? 0) }} participantes,
                        {{ number_format($counts['compositions'] ?? 0) }} composiciones y
                        {{ number_format(($counts['active_weapons'] ?? 0) + ($counts['inactive_weapons'] ?? 0)) }} armas.
                        Las {{ number_format($counts['linked_activities'] ?? 0) }} actividades indicadas arriba se conservarán,
                        pero perderán su vínculo con la CTA.
                    </p>
                </div>

                <form wire:submit="cleanup" class="space-y-4">
                    <label for="cleanup-confirmation" class="block text-sm font-medium text-content-light">
                        Escribe <span class="font-bold">BORRAR TODO</span> para habilitar la confirmación.
                    </label>
                    <input
                        id="cleanup-confirmation"
                        type="text"
                        wire:model="confirmationText"
                        autocomplete="off"
                        class="w-full rounded-md border border-base-300 bg-base-100 text-content-light focus:border-error focus:ring-error"
                    >
                    @error('confirmationText')
                        <p class="text-sm text-error">{{ $message }}</p>
                    @enderror

                    <div class="flex justify-end gap-3">
                        <button
                            type="button"
                            wire:click="cancelCleanup"
                            class="rounded-md border border-base-300 px-4 py-2 text-sm font-semibold text-content-light hover:bg-base-300"
                        >
                            Cancelar
                        </button>
                        <button
                            type="submit"
                            wire:loading.attr="disabled"
                            class="rounded-md bg-error px-4 py-2 text-sm font-semibold text-white hover:bg-error/80 disabled:opacity-50"
                        >
                            Confirmar eliminación
                        </button>
                    </div>
                </form>
            </div>
        </div>
    @endif
</div>
