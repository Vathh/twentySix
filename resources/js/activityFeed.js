/** Dociąganie starszych wpisów tablicy (sentinel lub przycisk). */

export function observeFeedEnd(node, onReach) {
	if (!node || typeof IntersectionObserver === 'undefined') {
		return;
	}

	const observer = new IntersectionObserver((entries) => {
		if (entries.some((entry) => entry.isIntersecting)) {
			onReach();
		}
	}, { rootMargin: '240px' });
	observer.observe(node);
}

export function registerHomeFeed(Alpine) {
	Alpine.data('homeFeed', (config) => ({
		extra: [],
		nextCursor: config.nextCursor ?? null,
		loading: false,
		error: '',
		paused: false,
		mode: config.mode === 'button' ? 'button' : 'scroll',

		init() {
			if (this.mode !== 'scroll') {
				return;
			}
			this.$nextTick(() => {
				observeFeedEnd(this.$root.querySelector('[data-feed-end]'), () => this.loadOlder());
			});
		},

		feedAgo(iso) {
			const date = new Date(iso);
			if (Number.isNaN(date.getTime())) return '';
			const minutes = Math.round((Date.now() - date.getTime()) / 60000);
			if (minutes < 1) return 'przed chwilą';
			if (minutes < 60) return minutes + ' min temu';
			const hours = Math.round(minutes / 60);
			if (hours < 24) return hours + ' godz. temu';
			const days = Math.round(hours / 24);
			if (days === 1) return 'wczoraj';
			if (days < 30) return days + ' dni temu';
			return date.toLocaleDateString('pl-PL');
		},

		retryOlder() {
			this.paused = false;
			this.error = '';
			this.loadOlder();
		},

		sentinelStillInView() {
			const end = this.$root.querySelector('[data-feed-end]');
			if (!end) return false;
			const rect = end.getBoundingClientRect();
			return rect.top < window.innerHeight + 240;
		},

		async loadOlder() {
			if (this.loading || this.paused || !this.nextCursor) return;
			this.loading = true;
			this.error = '';
			try {
				const response = await fetch(config.url + '?cursor=' + encodeURIComponent(this.nextCursor), {
					headers: {
						Accept: 'application/json',
						'X-Requested-With': 'XMLHttpRequest',
					},
				});
				if (!response.ok) {
					throw new Error('feed');
				}
				const data = await response.json();
				this.extra = this.extra.concat(data.items || []);
				this.nextCursor = data.nextCursor || null;
			} catch (error) {
				this.error = 'Nie udało się wczytać starszych wpisów.';
				this.paused = true;
			} finally {
				this.loading = false;
				if (this.mode === 'scroll') {
					this.$nextTick(() => {
						if (this.nextCursor && !this.paused && this.sentinelStillInView()) {
							this.loadOlder();
						}
					});
				}
			}
		},
	}));
}
