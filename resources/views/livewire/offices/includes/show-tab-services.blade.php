
            {{-- الخدمات والتجهيزات والأجهزة والمعدات: من «عناصر تجهيزات المقرات» بترتيب الفورم وعناوينها --}}
            @foreach (\App\Support\OfficeEquipment::sections($office, \App\Support\OfficeEquipment::items($office)) as $section)
                <div>
                    @if ($section['title'])
                        <div class="flex items-center gap-3 mb-4">
                            <div class="w-1 h-5 bg-[#c9a847] rounded-full"></div>
                            <h3 class="text-sm font-semibold text-zinc-600 dark:text-zinc-400 uppercase tracking-wide">{{ $section['title'] }}</h3>
                        </div>
                    @endif
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        @foreach ($section['rows'] as $row)
                            <div>
                                <p class="text-xs text-zinc-400 dark:text-zinc-500 mb-0.5">{{ $row['label'] }}</p>
                                <p class="text-sm font-medium text-zinc-800 dark:text-zinc-100">{{ $row['value'] ?? __('home.no_data') }}</p>
                            </div>
                        @endforeach
                    </div>
                </div>

                <div class="border-t border-zinc-100 dark:border-zinc-700"></div>
            @endforeach
            {{-- الأجهزة المعطلة --}}
            <div>
                <div class="flex items-center gap-3 mb-4">
                    <div class="w-1 h-5 bg-[#c9a847] rounded-full"></div>
                    <h3 class="text-sm font-semibold text-zinc-600 dark:text-zinc-400 uppercase tracking-wide">{{ __('home.section_broken_devices') }}</h3>
                </div>
                @if($office->brokenDevices->isNotEmpty())
                <div class="rounded-xl border border-zinc-200 dark:border-zinc-700 overflow-x-auto">
                    <table class="w-full max-sm:whitespace-nowrap text-sm text-right max-sm:[&_th]:px-2 max-sm:[&_td]:px-2">
                        <thead class="bg-zinc-50 dark:bg-zinc-800 text-zinc-500 dark:text-zinc-400 text-xs">
                            <tr>
                                <th class="px-4 py-2.5 font-medium">{{ __('home.select_device_type') }}</th>
                                <th class="px-4 py-2.5 font-medium">{{ __('home.device_count') }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-zinc-100 dark:divide-zinc-700">
                            @foreach($office->brokenDevices as $device)
                            <tr>
                                <td class="px-4 py-2.5 text-zinc-800 dark:text-zinc-100">{{ $device->deviceType->name ?? __('home.no_data') }}</td>
                                <td class="px-4 py-2.5 text-zinc-600 dark:text-zinc-300">{{ $device->count }}</td>
                            </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                @else
                <p class="text-sm text-zinc-400 dark:text-zinc-500 text-center py-4">{{ __('home.no_broken_devices') }}</p>
                @endif
            </div>
