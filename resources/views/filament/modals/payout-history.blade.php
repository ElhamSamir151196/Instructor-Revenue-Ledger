<div class="space-y-4">
    @forelse($payouts as $payout)
        <div class="rounded-lg border border-gray-200 dark:border-gray-700 p-4">
            <div class="flex items-center justify-between mb-2">
                <span class="text-sm font-semibold text-gray-700 dark:text-gray-300">
                    EGP {{ number_format($payout->amount_cents / 100, 2) }}
                </span>

                @php
                    $badgeColor = match($payout->status->value) {
                        'paid'       => 'bg-green-100 text-green-800 dark:bg-green-900 dark:text-green-200',
                        'pending'    => 'bg-gray-100 text-gray-800 dark:bg-gray-700 dark:text-gray-300',
                        'processing' => 'bg-blue-100 text-blue-800 dark:bg-blue-900 dark:text-blue-200',
                        'failed'     => 'bg-red-100 text-red-800 dark:bg-red-900 dark:text-red-200',
                        'unknown'    => 'bg-amber-100 text-amber-800 dark:bg-amber-900 dark:text-amber-200',
                        default      => 'bg-gray-100 text-gray-700',
                    };
                @endphp

                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium {{ $badgeColor }}">
                    {{ ucfirst($payout->status->value) }}
                </span>
            </div>

            <dl class="grid grid-cols-2 gap-x-4 gap-y-1 text-xs text-gray-500 dark:text-gray-400">
                @if($payout->provider_ref)
                    <dt class="font-medium">Provider Ref</dt>
                    <dd class="truncate font-mono">{{ $payout->provider_ref }}</dd>
                @endif

                <dt class="font-medium">Idempotency Key</dt>
                <dd class="truncate font-mono">{{ $payout->idempotency_key }}</dd>

                @if($payout->initiated_at)
                    <dt class="font-medium">Initiated</dt>
                    <dd>{{ $payout->initiated_at->diffForHumans() }}</dd>
                @endif

                @if($payout->confirmed_at)
                    <dt class="font-medium">Confirmed</dt>
                    <dd>{{ $payout->confirmed_at->diffForHumans() }}</dd>
                @endif
            </dl>
        </div>
    @empty
        <p class="text-sm text-gray-400 text-center py-6">No payouts found for this period.</p>
    @endforelse
</div>
