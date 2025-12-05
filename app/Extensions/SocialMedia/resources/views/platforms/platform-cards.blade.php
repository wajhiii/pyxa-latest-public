<div class="mt-10 grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 lg:grid-cols-5 gap-5">
    @foreach ($platforms as $platform)
        @php
            $image = 'vendor/social-media/icons/' . $platform->value . '.svg';
            $image_dark_version = 'vendor/social-media/icons/' . $platform->value . '-light.svg';
        @endphp

        <x-card
            class="lqd-social-media-card flex flex-col text-heading-foreground transition-all hover:scale-105 hover:border-heading-foreground/10 hover:shadow-lg hover:shadow-black/5"
            class:body="flex flex-col"
        >
            <figure class="mb-6 w-10 transition-all group-hover/card:scale-110 mx-auto">
                <img
                    @class(['w-full h-auto', 'dark:hidden' => file_exists($image_dark_version)])
                    src="{{ asset($image) }}"
                    alt="{{ $platform->name }}"
                />
                @if (file_exists($image_dark_version))
                    <img
                        class="hidden h-auto w-full dark:block"
                        src="{{ asset($image_dark_version) }}"
                        alt="{{ $platform->name }}"
                    />
                @endif
            </figure>

            <h4 class="mb-3 text-center text-lg font-semibold">
                {{ str($platform->name)->title() }}
            </h4>

            <a
                target="_blank"
                class="relative opacity-70 text-center text-sm"
                href="{{ route('late.connect', ['platform' => $platform->value]) }}"
            >
                @lang('Add New Account')
            </a>

            <!-- Full-card clickable overlay -->
            <a
                target="_blank"
                class="absolute inset-0 z-2"
                href="{{ route('late.connect', ['platform' => $platform->value]) }}"
            ></a>
        </x-card>
    @endforeach
</div>