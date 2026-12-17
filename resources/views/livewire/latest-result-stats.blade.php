<div wire:poll.60s>
    @if ($this->latestResults->isNotEmpty())
        <div class="space-y-6 latest-result-stats">
            <div class="flex items-center justify-between">
                <h2 class="flex items-center gap-x-2 text-base md:text-lg font-semibold text-zinc-900 dark:text-zinc-100">
                    <x-tabler-rocket class="size-5" />
                    {{ __('general.last_results') }}
                </h2>

                @auth
                    <x-filament::button
                        href="{{ url('admin/results') }}"
                        tag="a"
                        size="sm"
                    >
                        {{ __('general.view') }}
                    </x-filament::button>
                @endauth
            </div>

            <div class="space-y-4">
                @foreach ($this->latestResults as $item)
                    @php
                        /** @var \App\Models\Result $result */
                        $result = $item['result'];
                        $profileName = $item['name'];
                        $uniqueEgressFailure = $item['uniqueEgressFailure'] ?? false;
                        $externalIp = $result->ip_address;
                        $uniqueEgress = Arr::get($result->data, 'speedtest_lite.unique_egress', []);
                        $download = explode(' ', \App\Helpers\Bitrate::formatBits(\App\Helpers\Bitrate::bytesToBits($result->download)));
                        $upload = explode(' ', \App\Helpers\Bitrate::formatBits(\App\Helpers\Bitrate::bytesToBits($result->upload)));
                    @endphp

                    <div class="grid grid-cols-1 md:grid-cols-5 gap-6">
                        <x-filament::section class="col-span-1" icon="tabler-route" icon-size="md" :compact="true">
                            <x-slot name="heading">
                                {{ __('general.isp_profile') }}
                            </x-slot>

                            @if ($uniqueEgressFailure)
                                <x-slot name="afterHeader">
                                    <span class="inline-flex items-center gap-x-1 text-xs font-medium text-danger-600 dark:text-danger-400">
                                        <x-tabler-alert-triangle class="size-4" />
                                        {{ __('general.downtime_detected') }}
                                    </span>
                                </x-slot>
                            @endif

                            <p class="flex flex-col gap-y-1">
                                <span class="text-xl font-semibold tracking-tight text-zinc-900 dark:text-zinc-100">
                                    {{ $profileName ?? __('general.all_profiles') }}
                                </span>
                                <span class="text-sm text-zinc-600 dark:text-zinc-400">
                                    {{ $result->created_at->timezone(config('app.display_timezone'))->format(config('app.datetime_format')) }}
                                </span>
                                <span class="text-sm text-zinc-600 dark:text-zinc-400">
                                    {{ __('general.external_ip') }}:
                                    <span class="font-medium text-zinc-800 dark:text-zinc-200">
                                        {{ $externalIp ?: __('general.not_measured') }}
                                    </span>
                                </span>
                                @if ($uniqueEgressFailure && \App\Support\SpeedtestLite\EgressIdentityValidator::isIdentityFailure($result))
                                    @php
                                        $observedVia = Arr::get($uniqueEgress, 'observed_as_name')
                                            ?: Arr::get($uniqueEgress, 'observed_provider')
                                            ?: (Arr::get($uniqueEgress, 'observed_asn') ? 'AS'.Arr::get($uniqueEgress, 'observed_asn') : null);
                                    @endphp
                                    <span class="text-xs text-danger-600 dark:text-danger-400">
                                        {{ __('general.wrong_isp_path') }}
                                        @filled($observedVia)
                                            {{ __('general.exited_via') }}: {{ $observedVia }}
                                        @endfilled
                                    </span>
                                @elseif ($uniqueEgressFailure)
                                    <span class="text-xs text-danger-600 dark:text-danger-400">
                                        {{ __('general.failover_detected') }}
                                        @filled(Arr::get($uniqueEgress, 'matched_profile_name'))
                                            {{ __('general.matched_profile') }}: {{ Arr::get($uniqueEgress, 'matched_profile_name') }}
                                        @endfilled
                                    </span>
                                @endif
                            </p>
                        </x-filament::section>

                        <x-filament::section class="col-span-1" icon="tabler-download" icon-size="md" :compact="true">
                            <x-slot name="heading">
                                {{ __('general.download') }}
                            </x-slot>

                            @php
                                $downloadBenchmark = $uniqueEgressFailure ? null : Arr::get($result->benchmarks, 'download');
                                $downloadBenchmarkPassed = Arr::get($downloadBenchmark, 'passed', false);
                            @endphp

                            @filled($downloadBenchmark)
                                <x-slot name="afterHeader">
                                    <span @class([
                                        'inline-flex items-center gap-x-1 text-xs font-medium underline decoration-dotted decoration-1 decoration-zinc-500 underline-offset-4',
                                        'text-green-500 dark:text-green-400' => $downloadBenchmarkPassed,
                                        'text-amber-500 dark:text-amber-400' => ! $downloadBenchmarkPassed,
                                    ]) title="Benchmark {{ $downloadBenchmarkPassed ? 'passed' : 'failed' }}">
                                        @if ($downloadBenchmarkPassed)
                                            <x-tabler-circle-check class="size-4" />
                                        @else
                                            <x-tabler-alert-circle class="size-4" />
                                        @endif
                                        {{ Arr::get($downloadBenchmark, 'value').' '.str(Arr::get($downloadBenchmark, 'unit'))->title() }}
                                    </span>
                                </x-slot>
                            @endfilled

                            <p class="flex items-baseline gap-x-2">
                                @if ($uniqueEgressFailure)
                                    <span class="text-xl font-semibold tracking-tight text-zinc-900 dark:text-zinc-100">{{ __('general.not_measured') }}</span>
                                @else
                                    <span class="text-xl font-semibold tracking-tight text-zinc-900 dark:text-zinc-100">{{ $download[0] }}</span>
                                    <span class="text-sm text-zinc-600 dark:text-zinc-400">{{ $download[1].'ps' }}</span>
                                @endif
                            </p>
                        </x-filament::section>

                        <x-filament::section class="col-span-1" icon="tabler-upload" icon-size="md" :compact="true">
                            <x-slot name="heading">
                                {{ __('general.upload') }}
                            </x-slot>

                            @php
                                $uploadBenchmark = $uniqueEgressFailure ? null : Arr::get($result->benchmarks, 'upload');
                                $uploadBenchmarkPassed = Arr::get($uploadBenchmark, 'passed', false);
                            @endphp

                            @filled($uploadBenchmark)
                                <x-slot name="afterHeader">
                                    <span @class([
                                        'inline-flex items-center gap-x-1 text-xs font-medium underline decoration-dotted decoration-1 decoration-zinc-500 underline-offset-4',
                                        'text-green-500 dark:text-green-400' => $uploadBenchmarkPassed,
                                        'text-amber-500 dark:text-amber-400' => ! $uploadBenchmarkPassed,
                                    ]) title="Benchmark {{ $uploadBenchmarkPassed ? 'passed' : 'failed' }}">
                                        @if ($uploadBenchmarkPassed)
                                            <x-tabler-circle-check class="size-4" />
                                        @else
                                            <x-tabler-alert-triangle class="size-4" />
                                        @endif
                                        {{ Arr::get($uploadBenchmark, 'value').' '.str(Arr::get($uploadBenchmark, 'unit'))->title() }}
                                    </span>
                                </x-slot>
                            @endfilled

                            <p class="flex items-baseline gap-x-2">
                                @if ($uniqueEgressFailure)
                                    <span class="text-xl font-semibold tracking-tight text-zinc-900 dark:text-zinc-100">{{ __('general.not_measured') }}</span>
                                @else
                                    <span class="text-xl font-semibold tracking-tight text-zinc-900 dark:text-zinc-100">{{ $upload[0] }}</span>
                                    <span class="text-sm text-zinc-600 dark:text-zinc-400">{{ $upload[1].'ps' }}</span>
                                @endif
                            </p>
                        </x-filament::section>

                        <x-filament::section class="col-span-1" icon="tabler-clock-bolt" icon-size="md" :compact="true">
                            <x-slot name="heading">
                                {{ __('general.ping') }}
                            </x-slot>

                            @php
                                $pingBenchmark = $uniqueEgressFailure ? null : Arr::get($result->benchmarks, 'ping');
                                $pingBenchmarkPassed = Arr::get($pingBenchmark, 'passed', false);
                            @endphp

                            @filled($pingBenchmark)
                                <x-slot name="afterHeader">
                                    <span @class([
                                        'inline-flex items-center gap-x-1 text-xs font-medium underline decoration-dotted decoration-1 decoration-zinc-500 underline-offset-4',
                                        'text-green-500 dark:text-green-400' => $pingBenchmarkPassed,
                                        'text-amber-500 dark:text-amber-400' => ! $pingBenchmarkPassed,
                                    ]) title="Benchmark {{ $pingBenchmarkPassed ? 'passed' : 'failed' }}">
                                        @if ($pingBenchmarkPassed)
                                            <x-tabler-circle-check class="size-4" />
                                        @else
                                            <x-tabler-alert-triangle class="size-4" />
                                        @endif
                                        {{ Arr::get($pingBenchmark, 'value').' '.str(Arr::get($pingBenchmark, 'unit')) }}
                                    </span>
                                </x-slot>
                            @endfilled

                            <p class="flex items-baseline gap-x-2">
                                @if ($uniqueEgressFailure)
                                    <span class="text-xl font-semibold tracking-tight text-zinc-900 dark:text-zinc-100">{{ __('general.not_measured') }}</span>
                                @else
                                    <span class="text-xl font-semibold tracking-tight text-zinc-900 dark:text-zinc-100">{{ round($result->ping, 2) }}</span>
                                    <span class="text-sm text-zinc-600 dark:text-zinc-400">ms</span>
                                @endif
                            </p>
                        </x-filament::section>

                        <x-filament::section class="col-span-1" icon="tabler-square-percentage" icon-size="md" :compact="true">
                            <x-slot name="heading">
                                {{ __('results.packet_loss') }}
                            </x-slot>

                            <p class="flex items-baseline gap-x-2">
                                @if ($uniqueEgressFailure)
                                    <span class="text-xl font-semibold tracking-tight text-zinc-900 dark:text-zinc-100">{{ __('general.not_measured') }}</span>
                                @else
                                    <span class="text-xl font-semibold tracking-tight text-zinc-900 dark:text-zinc-100">{{ round($result->packet_loss, 2) }}</span>
                                    <span class="text-sm text-zinc-600 dark:text-zinc-400">%</span>
                                @endif
                            </p>
                        </x-filament::section>
                    </div>
                @endforeach
            </div>
        </div>
    @endif
</div>
