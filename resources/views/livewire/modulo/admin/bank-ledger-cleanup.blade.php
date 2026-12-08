<div class="space-y-6">
    <section class="rounded-lg border border-base-300 bg-base-200 p-6 shadow-sm">
        <div class="space-y-4">
            <div>
                <h3 class="text-lg font-bold text-error">Limpieza de libros bancarios</h3>
                <p class="mt-2 text-sm text-content-light/70">
                    Elimina los movimientos de los saldos personales y de la cuenta del gremio.
                    Los saldos personales y el saldo gremial quedarán en cero.
                </p>
            </div>

            <dl class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3">
                <div class="rounded border border-base-300 bg-base-300 p-3">
                    <dt class="text-sm text-content-light/70">Movimientos personales</dt>
                    <dd class="text-xl font-semibold">{{ number_format($counts['personal_movements'] ?? 0) }}</dd>
                    <dd class="mt-1 text-xs text-content-light/60">
                        {{ number_format($counts['personal_characters'] ?? 0) }} personajes afectados
                    </dd>
                </div>
                <div class="rounded border border-base-300 bg-base-300 p-3">
                    <dt class="text-sm text-content-light/70">Ingresos / egresos personales</dt>
                    <dd class="text-sm font-semibold">
                        {{ number_format(($counts['personal_income_cents'] ?? 0) / 100, 2, ',', '.') }}
                        /
                        {{ number_format(($counts['personal_expense_cents'] ?? 0) / 100, 2, ',', '.') }}
                    </dd>
                </div>
                <div class="rounded border border-base-300 bg-base-300 p-3">
                    <dt class="text-sm text-content-light/70">Movimientos del gremio</dt>
                    <dd class="text-xl font-semibold">
                        {{ number_format(($counts['guild_initial_movements'] ?? 0) + ($counts['guild_income_movements'] ?? 0) + ($counts['guild_expense_movements'] ?? 0)) }}
                    </dd>
                    <dd class="mt-1 text-xs text-content-light/60">
                        Iniciales: {{ number_format($counts['guild_initial_movements'] ?? 0) }},
                        ingresos: {{ number_format($counts['guild_income_movements'] ?? 0) }},
                        egresos: {{ number_format($counts['guild_expense_movements'] ?? 0) }}
                    </dd>
                </div>
                <div class="rounded border border-base-300 bg-base-300 p-3">
                    <dt class="text-sm text-content-light/70">Saldo actual del gremio</dt>
                    <dd class="text-xl font-semibold">{{ number_format($counts['guild_balance'] ?? 0) }}</dd>
                </div>
                <div class="rounded border border-base-300 bg-base-300 p-3">
                    <dt class="text-sm text-content-light/70">Solicitudes pendientes</dt>
                    <dd class="text-xl font-semibold">{{ number_format($counts['pending_withdrawals'] ?? 0) }}</dd>
                </div>
                <div class="rounded border border-base-300 bg-base-300 p-3">
                    <dt class="text-sm text-content-light/70">Solicitudes procesadas</dt>
                    <dd class="text-sm font-semibold">
                        Aprobadas: {{ number_format($counts['approved_withdrawals'] ?? 0) }},
                        rechazadas: {{ number_format($counts['rejected_withdrawals'] ?? 0) }}
                    </dd>
                </div>
            </dl>

            <div class="rounded-md border border-warning/40 bg-warning/10 p-4 text-sm text-content-light">
                <p class="font-semibold text-warning">Alcance y consecuencias</p>
                <ul class="mt-1 list-inside list-disc space-y-1">
                    <li>Se eliminan permanentemente ambos libros, incluyendo los movimientos iniciales del gremio.</li>
                    <li>Las actividades y las solicitudes de retiro se conservan; las aprobadas pierden el vínculo al movimiento eliminado.</li>
                    <li>No se permite limpiar mientras existan retiros pendientes; resuélvelos primero.</li>
                </ul>
            </div>

            <button
                type="button"
                wire:click="beginCleanup"
                class="rounded-md bg-error px-4 py-2 font-semibold text-white transition hover:bg-error/80"
            >
                Revisar y limpiar ambos libros
            </button>
        </div>
    </section>

    @if ($showConfirmation)
        <div
            class="fixed inset-0 z-50 flex items-center justify-center bg-black/70 p-4"
            role="dialog"
            aria-modal="true"
            aria-labelledby="bank-cleanup-confirmation-title"
        >
            <div class="w-full max-w-xl space-y-4 rounded-lg border border-error/50 bg-base-200 p-6 shadow-xl">
                <div>
                    <h3 id="bank-cleanup-confirmation-title" class="text-lg font-bold text-error">
                        Confirma la limpieza de ambos libros
                    </h3>
                    <p class="mt-2 text-sm text-content-light/80">
                        Se eliminarán {{ number_format($counts['personal_movements'] ?? 0) }} movimientos personales
                        y {{ number_format(($counts['guild_initial_movements'] ?? 0) + ($counts['guild_income_movements'] ?? 0) + ($counts['guild_expense_movements'] ?? 0)) }} movimientos del gremio.
                        Los saldos resultantes serán cero.
                    </p>
                    <p class="mt-2 text-sm text-content-light/80">
                        Actividades y solicitudes procesadas se conservarán. Esta acción no se puede deshacer desde la aplicación.
                    </p>
                </div>

                @if (($counts['pending_withdrawals'] ?? 0) > 0)
                    <div class="rounded-md border border-error/40 bg-error/10 p-3 text-sm text-error">
                        Hay {{ number_format($counts['pending_withdrawals']) }} solicitudes pendientes. Resuélvelas antes de limpiar.
                    </div>
                @endif

                <form wire:submit="cleanup" class="space-y-4">
                    <label for="bank-cleanup-confirmation" class="block text-sm font-medium text-content-light">
                        Escribe <span class="font-bold">LIMPIAR REGISTROS BANCARIOS</span> para confirmar.
                    </label>
                    <input
                        id="bank-cleanup-confirmation"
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
                            @disabled(($counts['pending_withdrawals'] ?? 0) > 0)
                            class="rounded-md bg-error px-4 py-2 text-sm font-semibold text-white hover:bg-error/80 disabled:opacity-50"
                        >
                            Confirmar limpieza
                        </button>
                    </div>
                </form>
            </div>
        </div>
    @endif
</div>
