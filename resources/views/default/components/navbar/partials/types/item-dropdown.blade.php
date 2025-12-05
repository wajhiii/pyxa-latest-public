@php
    $routeName = data_get($item, 'route');
    $routeSlug = data_get($item, 'route_slug');

    // Build parent href safely
    $href = \App\Helpers\Classes\Helper::hasRoute($routeName)
        ? ($routeSlug ? route($routeName, $routeSlug) : route($routeName))
        : route('default');

    // Parent active check
    $is_active = ($routeName && request()->routeIs($routeName)) || url()->current() === $href;

    // If any child is active, parent should be active and dropdown should be open
    foreach (data_get($item, 'children', []) as $child) {
        $childRoute = data_get($child, 'route');
        $childSlug  = data_get($child, 'route_slug');

        if (!\App\Helpers\Classes\Helper::hasRoute($childRoute)) {
            continue;
        }

        $childHref = $childSlug ? route($childRoute, $childSlug) : route($childRoute);
        $childActive = ($childRoute && request()->routeIs($childRoute)) || url()->current() === $childHref;

        if ($childActive) {
            $is_active = true;
            break;
        }
    }
@endphp

<x-navbar.item
    id="{{ data_get($item, 'parent_key') ? data_get($item, 'parent_key') . '-' : '' }}{{ data_get($item, 'key') }}"
    has-dropdown
>
    <x-navbar.link
        class="{{ data_get($item, 'class') }}"
        label="{{ __($item['label']) }}"
        href="{{ $href }}"
        icon="{{ $item['icon'] }}"
        active-condition="{{ $is_active ? '1' : '' }}"
        onclick="{{ data_get($item, 'onclick') ?? '' }}"
        badge="{{ data_get($item, 'badge') ?? '' }}"
        dropdown-trigger
    />

    {{-- Open dropdown when parent or any child is active --}}
    <x-navbar.dropdown.dropdown open="{{ $is_active ? '1' : '' }}">
        @foreach (data_get($item, 'children', []) as $child)
            @php
                $key        = data_get($child, 'key');
                $childRoute = data_get($child, 'route');
                $childSlug  = data_get($child, 'route_slug');

                if (!\App\Helpers\Classes\Helper::hasRoute($childRoute)) {
                    continue;
                }

                $childHref = $childSlug ? route($childRoute, $childSlug) : route($childRoute);
                $childActive = ($childRoute && request()->routeIs($childRoute)) || url()->current() === $childHref;
            @endphp

            @if (\App\Helpers\Classes\PlanHelper::planMenuCheck($userPlan, $key))
                @if (data_get($child, 'show_condition', true))
                    <x-navbar.dropdown.item>
                        <x-navbar.dropdown.link
                            icon="{{ $child['icon'] ?? '' }}"
                            label="{{ __($child['label']) }}"
                            href="{{ $childHref }}"
                            target="_self"
                            badge="{{ data_get($child, 'badge') ?? '' }}"
                            active-condition="{{ $childActive ? '1' : '' }}"
                            onclick="{{ data_get($child, 'onclick') ?? '' }}"
                        />
                    </x-navbar.dropdown.item>
                @endif
            @endif
        @endforeach
    </x-navbar.dropdown.dropdown>
</x-navbar.item>