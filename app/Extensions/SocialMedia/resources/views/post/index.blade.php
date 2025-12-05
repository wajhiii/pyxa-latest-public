@php
    use App\Extensions\SocialMedia\System\Enums\PlatformEnum;

    $sort_buttons = [
        [
            'label' => __('Date'),
            'sort' => 'created_at',
        ],
        [
            'label' => __('Status'),
            'sort' => 'status',
        ],
        [
            'label' => __('Platform'),
            'sort' => 'platform',
        ],
    ];

    $filter_buttons = [
        [
            'label' => __('All'),
            'filter' => 'all',
        ],
    ];

    $filter = request()->query('filter', 'all');

    foreach ($platforms as $platform) {
        $filter_buttons[] = [
            'label' => str($platform->name)->title(),
            'filter' => $platform->name,
        ];
    }
@endphp

@extends('panel.layout.app', ['disable_tblr' => true])
@section('title', __('Social Media Posts'))

@section('titlebar_actions')
    @include('social-media::components.create-post-dropdown', ['platforms' => $platforms])
@endsection

@section('titlebar_after')
    <div class="flex flex-wrap items-center justify-between gap-2">
        <form
            class="lqd-filter-list flex flex-wrap items-center gap-x-4 gap-y-2 text-heading-foreground max-sm:gap-3"
            action="{{ route('dashboard.user.social-media.post.index', ['listOnly' => 'true']) }}"
            method="GET"
            x-init
            x-target="lqd-posts-container"
            @submit="$store.socialMediaPostsFilter.changePage('1')"
        >
            <input
                type="hidden"
                name="sort"
                :value="$store.socialMediaPostsFilter.sort"
            >
            <input
                type="hidden"
                name="page"
                value="1"
            >
            <input
                type="hidden"
                name="sortAscDesc"
                :value="$store.socialMediaPostsFilter.sortAscDesc"
            >
            @foreach ($filter_buttons as $button)
                <x-button
                    @class([
                        'lqd-filter-btn inline-flex rounded-full px-2.5 py-0.5 transition-colors hover:bg-foreground/5 [&.active]:bg-foreground/5 hover:translate-y-0 text-2xs leading-tight',
                        'active' => $filter == $button['filter'],
                    ])
                    tag="button"
                    type="submit"
                    name="filter"
                    value="{{ $button['filter'] }}"
                    variant="ghost"
                    ::class="{ active: $store.socialMediaPostsFilter.filter === '{{ $button['filter'] }}' }"
                    @click="$store.socialMediaPostsFilter.changeFilter('{{ $button['filter'] }}')"
                >
                    {{ $button['label'] }}
                </x-button>
            @endforeach
        </form>

        <div class="flex items-center gap-3">
            <x-dropdown.dropdown
                anchor="end"
                offsetY="1rem"
            >
                <x-slot:trigger
                    class="whitespace-nowrap px-2 py-1"
                    variant="link"
                    size="xs"
                >
                    {{ __('Sort by:') }}
                    <x-tabler-arrows-sort class="size-4 shrink-0" />
                </x-slot:trigger>

                <x-slot:dropdown
                    class="overflow-hidden text-2xs font-medium"
                >
                    <form
                        class="lqd-sort-list flex flex-col"
                        action="{{ route('dashboard.user.social-media.post.index', ['listOnly' => 'true']) }}"
                        method="GET"
                        x-init
                        x-target="lqd-posts-container"
                        @submit="$store.socialMediaPostsFilter.changePage('1')"
                    >
                        <input
                            type="hidden"
                            name="filter"
                            :value="$store.socialMediaPostsFilter.filter"
                        >
                        <input
                            type="hidden"
                            name="page"
                            value="1"
                        >
                        <input
                            type="hidden"
                            name="sortAscDesc"
                            :value="$store.socialMediaPostsFilter.sortAscDesc"
                        >
                        @foreach ($sort_buttons as $button)
                            <button
                                class="group flex w-full items-center gap-1 px-3 py-2 hover:bg-foreground/5 [&.active]:bg-foreground/5"
                                :class="$store.socialMediaPostsFilter.sort === '{{ $button['sort'] }}' && 'active'"
                                name="sort"
                                value="{{ $button['sort'] }}"
                                @click="$store.socialMediaPostsFilter.changeSort('{{ $button['sort'] }}')"
                            >
                                {{ $button['label'] }}
                                <x-tabler-caret-down-filled
                                    class="size-3 opacity-0 transition-all group-[&.active]:opacity-80"
                                    ::class="$store.socialMediaPostsFilter.sortAscDesc === 'asc' && 'rotate-180'"
                                />
                            </button>
                        @endforeach
                    </form>
                </x-slot:dropdown>
            </x-dropdown.dropdown>

            <div class='lqd-posts-view-toggle lqd-docs-view-toggle lqd-view-toggle relative z-1 flex w-full items-center gap-2 lg:ms-auto lg:justify-end')>
                <button
                    class="lqd-view-toggle-trigger inline-flex size-7 items-center justify-center rounded-md transition-colors hover:bg-foreground/5 [&.active]:bg-foreground/5"
                    :class="$store.socialMediaPostsViewMode.socialMediaPostsViewMode === 'list' && 'active'"
                    x-init
                    @click="$store.socialMediaPostsViewMode.change('list')"
                    title="List view"
                >
                    <x-tabler-list
                        class="size-5"
                        stroke-width="1.5"
                    />
                </button>
                <button
                    class="lqd-view-toggle-trigger inline-flex size-7 items-center justify-center rounded-md transition-colors hover:bg-foreground/5 [&.active]:bg-foreground/5"
                    :class="$store.socialMediaPostsViewMode.socialMediaPostsViewMode === 'grid' && 'active'"
                    x-init
                    @click="$store.socialMediaPostsViewMode.change('grid')"
                    title="Grid view"
                >
                    <x-tabler-layout-grid
                        class="size-5"
                        stroke-width="1.5"
                    />
                </button>
            </div>
        </div>
    </div>
@endsection

@section('content')
    <div class="py-10">
        @include('social-media::components.post.posts-container', ['posts' => $posts, 'filter' => $filter])
    </div>
@endsection
@push('script')
	<script>
		(() => {
			document.addEventListener('alpine:init', () => {
				Alpine.data('socialMediaPosts', () => ({
					modalOpen: false,
					loadingState: 'loading',
					prevPostUrl: null,
					nextPostUrl: null,
					async submitDuplicate() {
						let form = this.$refs.form;

						let formData = new FormData(form);
						try {
							let response = await fetch(formData.get('route'), {
								method: "POST",
								headers: {
									"X-CSRF-TOKEN": document.querySelector('meta[name="csrf-token"]').getAttribute('content'),
									"Accept": "application/json"
								},
								body: formData // JSON yerine FormData nesnesini direkt gönderiyoruz
							});

							let result = await response.json();

							if (result.status === 'success') {
								toastr.success(result.message);
								window.location = `${result.redirect}`;
								this.setModalOpen(false);
							}else {
								toastr.error(result.message);
							}
						} catch (error) {
							console.error("Hata:", error);
						}
					},
					setModalOpen(state) {
						if (state === this.modalOpen) return;

						this.setLoadingState('loading');
						this.modalOpen = state;

						if (!this.modalOpen) {
							const url = new URL(window.location);
							url.searchParams.delete('show');
							window.history.replaceState({}, document.title, url);
						}
					},
					setLoadingState(state) {
						if (state === this.loadingState) return;

						this.loadingState = state;
					},
					onAjaxBefore() {
						this.$dispatch('modal:open');
						this.setLoadingState('loading');
					},
					onAjaxSuccess() {
						const { url } = this.$event.detail;
						this.setLoadingState('loaded');

						if (url) {
							const postId = url.split('/').pop();
							const newUrl = new URL(window.location);
							newUrl.searchParams.set('show', postId);
							window.history.replaceState({}, document.title, newUrl);
						}
					},
					onAjaxError() {
						this.$dispatch('modal:close');
						toastr.error('{{ __('Failed fetching post.') }}.');
					},
				}));
			});
		})();
	</script>
    <script>
    // Helpers
    function showModal() {
        const modal = document.getElementById('analyticsModal');
        const card  = document.getElementById('analyticsCard');
        const back  = document.getElementById('analyticsBackdrop');

        modal.classList.remove('hidden');
        requestAnimationFrame(() => {
        back.classList.remove('opacity-0');
        back.classList.add('opacity-100');
        card.classList.remove('translate-y-4', 'opacity-0');
        card.classList.add('translate-y-0', 'opacity-100');
        });

        // close on Esc
        document.addEventListener('keydown', escCloser);
        // close on backdrop click
        back.addEventListener('click', closeAnalyticsModal, { once: true });
    }

    function hideModal() {
        const modal = document.getElementById('analyticsModal');
        const card  = document.getElementById('analyticsCard');
        const back  = document.getElementById('analyticsBackdrop');

        back.classList.remove('opacity-100');
        back.classList.add('opacity-0');
        card.classList.add('translate-y-4', 'opacity-0');
        card.classList.remove('translate-y-0', 'opacity-100');

        setTimeout(() => modal.classList.add('hidden'), 180);
        document.removeEventListener('keydown', escCloser);
    }

    function escCloser(e){ if(e.key === 'Escape') closeAnalyticsModal(); }
    function closeAnalyticsModal(){ hideModal(); }

    // ---- Date & number utils ----
    function formatDate(value) {
        if (value === null || value === undefined || value === '') return '—';

        // Accept ISO strings or epoch (seconds / millis)
        let d;
        if (typeof value === 'number') {
        d = new Date(value < 1e12 ? value * 1000 : value);
        } else {
        // Some backends return e.g. "2025-11-05T14:25:00.000Z"
        const parsed = Date.parse(value);
        if (Number.isNaN(parsed)) return escapeHtml(String(value));
        d = new Date(parsed);
        }

        // Format like: "Nov 5, 2025, 2:25 PM"
        return new Intl.DateTimeFormat(undefined, {
        dateStyle: 'medium',
        timeStyle: 'short'
        }).format(d);
    }

    function formatNumber(n){
        const num = Number(n);
        if (!Number.isFinite(num)) return String(n ?? '0');
        return new Intl.NumberFormat().format(num);
    }

    function escapeHtml(s){
        return String(s)
        .replaceAll('&','&amp;')
        .replaceAll('<','&lt;')
        .replaceAll('>','&gt;')
        .replaceAll('"','&quot;')
        .replaceAll("'",'&#039;');
    }

    // ---- Views ----
    function kpiCard(label, value) {
        const v = (value ?? 0);
        return `
        <div class="rounded-xl border border-black/5 dark:border-white/10 p-4 bg-gradient-to-b from-black/[0.02] to-transparent dark:from-white/[0.03]">
            <p class="text-xs uppercase tracking-wide text-black/60 dark:text-white/60">${escapeHtml(label)}</p>
            <p class="mt-1 text-xl font-semibold">${formatNumber(v)}</p>
        </div>
        `;
    }

    function rateLimitView() {
        return `
        <div class="rounded-xl border border-yellow-300 bg-yellow-50 text-yellow-900 p-4 dark:bg-yellow-600/10 dark:text-yellow-200 dark:border-yellow-600/30">
            <div class="font-semibold mb-1">Rate limit exceeded</div>
            <p class="text-sm">Please try again in a little while.</p>
        </div>
        `;
    }

    function errorView(msg) {
        return `
        <div class="rounded-xl border border-red-300 bg-red-50 text-red-900 p-4 dark:bg-red-600/10 dark:text-red-200 dark:border-red-600/30">
            <div class="font-semibold mb-1">Unable to load analytics</div>
            <p class="text-sm">${escapeHtml(msg)}</p>
        </div>
        `;
    }
function kpiCard(label, value) {
    const icons = {
        "Likes": `<x-tabler-heart class="size-6 text-primary" />`,
        "Comments": `<x-tabler-message-circle class="size-6 text-primary" />`,
        "Shares": `<x-tabler-share class="size-6 text-primary" />`,
        "Views": `<x-tabler-eye class="size-6 text-primary" />`,
        "Impressions": `<x-tabler-chart-bar class="size-6 text-primary" />`,
        "Reach": `<x-tabler-antenna class="size-6 text-primary" />`,
        "Clicks": `<x-tabler-hand-click class="size-6 text-primary" />`,
        "Profile Visits": `<x-tabler-user class="size-6 text-primary" />`,
    };

    return `
        <div class="rounded-xl border border-black/5 dark:border-white/10 p-4 bg-gradient-to-b
                    from-black/[0.02] to-transparent dark:from-white/[0.03] text-center">

            <div class="mb-3 flex justify-center">
                ${icons[label] || `<x-tabler-chart-bar class="size-6 text-primary" />`}
            </div>

            <p class="text-xs uppercase tracking-wide text-black/60 dark:text-white/60">${escapeHtml(label)}</p>
            <p class="mt-1 text-2xl font-semibold">${formatNumber(value ?? 0)}</p>
        </div>
    `;
}
    // ---- Main entry ----
    function openAnalyticsModal(postId) {
        const content = document.getElementById('analyticsContent');
        // Loading skeleton
        content.innerHTML = `
        <div class="animate-pulse">
            <div class="h-4 w-40 rounded bg-black/10 dark:bg-white/10 mb-3"></div>
            <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-4 gap-3">
            <div class="h-20 rounded-lg bg-black/10 dark:bg-white/10"></div>
            <div class="h-20 rounded-lg bg-black/10 dark:bg-white/10"></div>
            <div class="h-20 rounded-lg bg-black/10 dark:bg-white/10"></div>
            <div class="h-20 rounded-lg bg-black/10 dark:bg-white/10"></div>
            </div>
        </div>
        `;
        showModal();

        // Hit your route: GET /dashboard/user/social-media/analytics/{post}
        fetch(`/dashboard/user/social-media/analytics/${encodeURIComponent(postId)}`)
        .then(r => r.json().then(j => ({ ok: r.ok, status: r.status, body: j })))
        .then(({ ok, status, body }) => {
            if (status === 429 || body.status === 'rate_limit') {
            content.innerHTML = rateLimitView();
            return;
            }
            if (!ok || body.success === false) {
            content.innerHTML = errorView(body.message || 'Failed to load analytics.');
            return;
            }

            // Normalize payload shapes:
            // { analytics: { success:true, analytics:{...} } } OR { analytics:{...} }
            // Normalize payload shapes:
            const analyticsContainer = body.analytics || {};
            const a = analyticsContainer.analytics || analyticsContainer;

            // ✅ Detect syncing analytics
            const isSyncing = (
                body.message?.toLowerCase().includes("sync") ||
                a?.lastUpdated === null ||
                body.syncStatus === "pending" ||
                (body.platformAnalytics && body.platformAnalytics.some(p => p.syncStatus === "pending"))
            );

            // ✅ Build “syncing” notice
            const syncingNotice = isSyncing
                ? `
                    <div class="rounded-xl border border-blue-300 bg-blue-50 text-blue-900 p-4
                                dark:bg-blue-600/10 dark:text-blue-200 dark:border-blue-600/30 mb-4">
                        <div class="font-semibold mb-1">Analytics are still syncing…</div>
                        <p class="text-sm">
                            ${escapeHtml(body.message || "GetLate is still gathering analytics from the platform.")}
                        </p>
                    </div>
                `
                : "";

            // ✅ Build KPI cards
            const kpis = [
                ["Likes", a.likes ?? a.likeCount],
                ["Comments", a.comments ?? a.commentCount],
                ["Shares", a.shares ?? a.shareCount ?? a.reposts],
                ["Views", a.views ?? a.viewCount ?? a.videoViews],
                ["Impressions", a.impressions],
                ["Reach", a.reach],
                ["Clicks", a.clicks ?? a.linkClicks],
                ["Profile Visits", a.profileVisits],
            ].filter(([, v]) => v !== undefined && v !== null);

            // ✅ Build details table
            const rows = Object.entries(a || {}).map(([k, v]) => {
                const val = (v === null || v === undefined)
                    ? "—"
                    : (typeof v === "object" ? JSON.stringify(v) : String(v));

                return `
                    <tr class="border-b border-black/5 dark:border-white/10">
                        <td class="px-3 py-2 text-sm font-medium">${escapeHtml(k)}</td>
                        <td class="px-3 py-2 text-sm">${escapeHtml(val)}</td>
                    </tr>
                `;
            }).join("");

            // ✅ Format timestamp
            const lastUpdated = a.lastUpdated
                ? new Date(a.lastUpdated).toLocaleString()
                : "—";

            // ✅ Insert HTML
content.innerHTML = `
    ${syncingNotice}

    <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-4 gap-5">
        ${kpis.length
            ? kpis.map(([label, val]) => kpiCard(label, val)).join('')
            : `<div class="col-span-full text-sm text-black/60 dark:text-white/60">No analytics yet.</div>`
        }
    </div>

    <div class="mt-6 text-xs opacity-60">
        <strong>Last Updated:</strong> ${formatDate(a.lastUpdated)}
    </div>
`;
        })
        .catch(() => {
            const content = document.getElementById('analyticsContent');
            content.innerHTML = errorView('Network error fetching analytics.');
        });
    }
    </script>
@endpush
