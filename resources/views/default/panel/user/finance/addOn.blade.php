@php
    $team = Auth::user()->getAttribute('team');
    $teamManager = Auth::user()->getAttribute('teamManager');
@endphp
@extends('panel.layout.app', ['disable_tblr' => true])
@section('title', __('Add-On'))
@section('titlebar_actions', '')
 

@section('content')
<div class="py-10">
    <div class="flex flex-col gap-14">

        <div class="w-full">
            <h2 class="mb-5">{{ __('Select an Add-On') }}:</h2>
            <p class="mb-5 lg:w-1/3">
                @lang('Choose the best Add-On that suits your creative journey.')
            </p>
            <div class="grid scroll-mt-28 grid-cols-1 gap-6 md:grid-cols-2 lg:grid-cols-4">
                @php
                    $plans = [
                        [
                            'name' => 'AI VIDEO PRO',
                            'price' => '39.00',
                            'url' => 'https://pyxa.ai/standalone/video-pro'
                        ],                    
                    ];
                @endphp

                @foreach ($plans as $plan)
                    <div class="lqd-price-table w-full rounded-3xl border bg-background shadow-[0_7px_20px_rgba(0,0,0,0.04)] p-7 flex flex-col">
                       
                        <p class="text-base font-bold mb-4">{{ $plan['name'] }}</p>
                       <div class="mb-4 text-[24px] font-bold text-heading-foreground space-y-1">
                            <div>
                                <small class="text-sm font-normal">{{ $currency->symbol ?? '$' }}</small>{{ $plan['price'] }}
                            </div>
                            @if (!empty($plan['secondary_price']))
                                <div>
                                    OR <small class="text-sm font-normal">{{ $currency->symbol ?? '$' }}</small>{{ $plan['secondary_price'] }}
                                </div>
                            @endif
                        </div>

                        <div class="mt-auto text-center">
                           <a
                                href="{{ $plan['url'] }}?ref={{ urlencode(Auth::user()->email) }}"
                                target="_blank"
                                class="inline-block w-full rounded-xl bg-primary px-6 py-3 text-white text-sm font-semibold shadow hover:bg-primary/90 transition-all"
                            >
                                {{ __('Click For More Info') }}
                            </a>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    </div>
</div>
@endsection
