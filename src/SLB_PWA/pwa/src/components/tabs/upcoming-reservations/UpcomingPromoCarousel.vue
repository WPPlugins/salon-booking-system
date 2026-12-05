<template>
    <section v-if="isVisible" class="upcoming-promos" aria-labelledby="upcoming-promos-heading">
        <div class="upcoming-promos__header">
            <h2 id="upcoming-promos-heading" class="upcoming-promos__title">
                {{ getLabel('upcomingPromosSectionTitle') }}
            </h2>
            <a
                v-if="extensionsUrl"
                :href="extensionsUrl"
                class="upcoming-promos__see-all"
                target="_blank"
                rel="noopener noreferrer"
            >{{ getLabel('upcomingPromosSeeAllLabel') }}</a>
            <div v-if="canScrollBack || canScrollForward" class="upcoming-promos__arrows">
                <!-- aria-disabled, not disabled: a disabled button would lose keyboard focus at either end. -->
                <button
                    type="button"
                    class="upcoming-promos__arrow"
                    aria-controls="upcoming-promos-track"
                    :aria-label="getLabel('upcomingPromosPreviousLabel')"
                    :aria-disabled="!canScrollBack"
                    @click="scrollCards(-1)"
                >
                    <font-awesome-icon icon="fa-solid fa-chevron-left" />
                </button>
                <button
                    type="button"
                    class="upcoming-promos__arrow"
                    aria-controls="upcoming-promos-track"
                    :aria-label="getLabel('upcomingPromosNextLabel')"
                    :aria-disabled="!canScrollForward"
                    @click="scrollCards(1)"
                >
                    <font-awesome-icon icon="fa-solid fa-chevron-right" />
                </button>
            </div>
            <button
                type="button"
                class="upcoming-promos__hide"
                :aria-label="getLabel('upcomingPromosHideLabel')"
                :title="getLabel('upcomingPromosHideLabel')"
                @click="hide"
            >
                <font-awesome-icon icon="fa-solid fa-xmark" />
            </button>
        </div>
        <ul
            id="upcoming-promos-track"
            ref="track"
            class="upcoming-promos__track"
            role="list"
            @scroll.passive="updateArrows"
        >
            <li v-for="(slide, index) in slides" :key="`${slide.href}-${index}`" class="upcoming-promos__item">
                <component
                    :is="slide.href ? 'a' : 'div'"
                    v-bind="slide.href ? { href: slide.href, target: '_blank', rel: 'noopener noreferrer' } : {}"
                    class="promo-card"
                    :class="{
                        'promo-card--license': slide.licensePromo,
                        'promo-card--dummy': slide.dummy,
                    }"
                >
                    <!-- Decorative: the title and text below say what the banner says. -->
                    <span class="promo-card__media" aria-hidden="true">
                        <img
                            v-if="imageFor(slide)"
                            :key="imageFor(slide)"
                            :src="imageFor(slide)"
                            class="promo-card__image"
                            alt=""
                            width="768"
                            height="432"
                            loading="lazy"
                            decoding="async"
                            referrerpolicy="no-referrer"
                            @error="onImageError(imageFor(slide))"
                        />
                        <font-awesome-icon v-else :icon="slide.icon" />
                    </span>
                    <span class="promo-card__content">
                        <span v-if="slide.category" class="promo-card__category">{{ slide.category }}</span>
                        <span class="promo-card__title">{{ slide.title }}</span>
                        <span v-if="slide.body" class="promo-card__body">{{ slide.body }}</span>
                        <span v-if="slide.href" class="promo-card__cta">{{ slide.cta }}</span>
                    </span>
                </component>
            </li>
        </ul>
    </section>
</template>

<script>
const HIDDEN_UNTIL_KEY = 'sln_pwa_promos_hidden_until';
const HIDE_DURATION_MS = 30 * 24 * 60 * 60 * 1000;

function isHiddenOnThisDevice() {
    try {
        return Number(localStorage.getItem(HIDDEN_UNTIL_KEY)) > Date.now();
    } catch (e) {
        // Storage can be blocked (e.g. private browsing)
        return false;
    }
}

/** Heuristic icons for store-driven add-on titles (Font Awesome solid). */
function iconForPromoTitle(title) {
    const t = (title || '').toLowerCase();
    if (t.includes('sms') || t.includes('text message') || t.includes('ovh') || t.includes('twilio')) {
        return 'fa-solid fa-bell';
    }
    if (t.includes('mail') || t.includes('email') || t.includes('communicator') || t.includes('mailchimp')) {
        return 'fa-solid fa-globe';
    }
    if (t.includes('woo') || t.includes('stripe') || t.includes('paypal') || t.includes('payment')) {
        return 'fa-solid fa-store';
    }
    if (t.includes('calendar') || t.includes('google') || t.includes('outlook') || t.includes('apple')) {
        return 'fa-solid fa-calendar-days';
    }
    if (t.includes('price') || t.includes('dynamic')) {
        return 'fa-solid fa-chart-simple';
    }
    if (t.includes('note') || t.includes('soap')) {
        return 'fa-solid fa-pen-to-square';
    }
    if (t.includes('geo') || t.includes('location') || t.includes('multi-shop') || t.includes('branch')) {
        return 'fa-solid fa-globe';
    }
    if (t.includes('package') || t.includes('bundle') || t.includes('membership')) {
        return 'fa-solid fa-medal';
    }
    return 'fa-solid fa-puzzle-piece';
}

/** Placeholder slides when window.slnPWA.dummy_promo_cards is true (sln_pwa_dummy_promo_cards filter). */
function getDummyPromoSlides(pricingUrl, ctaLabel) {
    return [
        {
            dummy: true,
            icon: 'fa-solid fa-circle-plus',
            title: 'Sample: new add-on slot',
            body: 'Dummy promo card for layout and carousel testing. Replace with real campaigns in production.',
            href: pricingUrl,
            cta: ctaLabel,
        },
        {
            dummy: true,
            icon: 'fa-solid fa-globe',
            title: 'Sample: booking widget',
            body: 'Placeholder copy. Use this strip to highlight features, integrations, or seasonal offers.',
        },
        {
            dummy: true,
            icon: 'fa-solid fa-images',
            title: 'Sample: gallery & media',
            body: 'Third dummy card so horizontal snap scrolling is easy to verify on a phone.',
            href: pricingUrl,
            cta: ctaLabel,
        },
    ];
}

export default {
    name: 'UpcomingPromoCarousel',
    data() {
        return {
            hidden: isHiddenOnThisDevice(),
            /** Image URLs that did not load. */
            failedImages: [],
            canScrollBack: false,
            canScrollForward: false,
        };
    },
    mounted() {
        this.updateArrows();
        // Also runs when the tab becomes visible: until then the track has no width.
        if (this.$refs.track && typeof ResizeObserver !== 'undefined') {
            this._resizeObserver = new ResizeObserver(() => this.updateArrows());
            this._resizeObserver.observe(this.$refs.track);
        }
    },
    beforeUnmount() {
        this._resizeObserver?.disconnect();
    },
    computed: {
        isVisible() {
            return window.slnPWA?.can_view_promos === true && !this.hidden && this.slides.length > 0;
        },
        extensionsUrl() {
            return window.slnPWA?.extensions_url || '';
        },
        slides() {
            const pricingUrl = window.slnPWA?.pro_pricing_url || '#';
            const learnMore = this.getLabel('upcomingPromoCtaLabel') || 'Learn more';
            const licenseLast = this.buildLicenseUpgradeSlide(pricingUrl, learnMore);

            // An empty list means there is nothing left to promote; anything else that
            // is not a list means the store catalog is unavailable.
            const featured = window.slnPWA?.featured_addon_promos;
            const rest = Array.isArray(featured)
                ? featured.map((item) => ({
                    icon: iconForPromoTitle(item.title),
                    title: item.title || '',
                    body: item.body || '',
                    href: item.href || '',
                    cta: item.cta || learnMore,
                    category: typeof item.category === 'string' ? item.category.trim() : '',
                    images: [item.image, item.image_full].filter(Boolean),
                }))
                : this.buildLegacyPromoSlides(pricingUrl, learnMore);

            if (licenseLast) {
                return [...rest, licenseLast];
            }
            return rest;
        },
    },
    methods: {
        updateArrows() {
            const track = this.$refs.track;
            if (!track) {
                return;
            }
            // Scroll positions can be fractions of a pixel, or past the ends while bouncing
            const end = track.scrollWidth - track.clientWidth;
            this.canScrollBack = track.scrollLeft > 1;
            this.canScrollForward = track.scrollLeft < end - 1;
        },
        /** Moves by the number of cards that fit completely, so none is skipped. */
        scrollCards(direction) {
            const track = this.$refs.track;
            const [first, second] = track.children;
            if (!second) {
                return;
            }
            const step = second.offsetLeft - first.offsetLeft;
            const count = Math.max(1, Math.floor(track.clientWidth / step));
            const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
            track.scrollBy({
                left: direction * count * step,
                behavior: reduceMotion ? 'auto' : 'smooth',
            });
        },
        hide() {
            this.hidden = true;
            try {
                localStorage.setItem(HIDDEN_UNTIL_KEY, String(Date.now() + HIDE_DURATION_MS));
            } catch (e) {
                // Storage is blocked: the section stays hidden until this screen is reopened
            }
        },
        /** First image that has not failed: small copy, then full size; the icon shows when none is left. */
        imageFor(slide) {
            return (slide.images || []).find((url) => !this.failedImages.includes(url)) || '';
        },
        onImageError(url) {
            this.failedImages.push(url);
        },
        buildLicenseUpgradeSlide(pricingUrl, fallbackCta) {
            const raw = window.slnPWA?.license_upgrade_promo;
            if (!raw || !raw.kind) {
                return null;
            }
            if (raw.kind === 'free_pro') {
                return {
                    licensePromo: true,
                    icon: 'fa-solid fa-unlock',
                    title: this.getLabel('pwaLicensePromoFreeProTitle') || '',
                    body: this.getLabel('pwaLicensePromoFreeProBody') || '',
                    href: raw.href || pricingUrl,
                    cta: this.getLabel('pwaLicensePromoFreeProCta') || fallbackCta,
                };
            }
            if (raw.kind === 'basic_business') {
                return {
                    licensePromo: true,
                    icon: 'fa-solid fa-rocket',
                    title: this.getLabel('pwaLicensePromoBasicBusinessTitle') || '',
                    body: this.getLabel('pwaLicensePromoBasicBusinessBody') || '',
                    href: raw.href || pricingUrl,
                    cta: this.getLabel('pwaLicensePromoBasicBusinessCta') || fallbackCta,
                };
            }
            return null;
        },
        buildLegacyPromoSlides(pricingUrl, cta) {
            const base = [
                {
                    icon: 'fa-solid fa-chart-simple',
                    title: this.getLabel('upcomingPromo1Title') || 'Dynamic pricing',
                    body: this.getLabel('upcomingPromo1Body') || '',
                    href: pricingUrl,
                    cta,
                },
                {
                    icon: 'fa-solid fa-bell',
                    title: this.getLabel('upcomingPromo2Title') || 'SMS notifications',
                    body: this.getLabel('upcomingPromo2Body') || '',
                },
                {
                    icon: 'fa-solid fa-medal',
                    title: this.getLabel('upcomingPromo3Title') || 'Full mobile workflow',
                    body: this.getLabel('upcomingPromo3Body') || '',
                    href: pricingUrl,
                    cta,
                },
            ];
            if (window.slnPWA?.dummy_promo_cards === true) {
                return [...base, ...getDummyPromoSlides(pricingUrl, cta)];
            }
            return base;
        },
    },
};
</script>

<style scoped>
.upcoming-promos {
    margin-top: 24px;
    padding: 20px 0;
    border-top: 1px solid var(--color-border);
    flex-shrink: 0;
    text-align: left;
}

.upcoming-promos__header {
    display: flex;
    align-items: center;
    gap: 4px;
    margin-bottom: 8px;
}

.upcoming-promos__title {
    flex: 1;
    min-width: 0;
    margin: 0;
    font-size: 16px;
    font-weight: 700;
    line-height: 1.3;
    color: var(--color-text-primary);
}

.upcoming-promos__see-all {
    padding: 12px 4px;
    font-size: 13px;
    font-weight: 600;
    color: var(--color-primary);
    text-decoration: none;
}

.upcoming-promos__see-all:hover {
    text-decoration: underline;
}

.upcoming-promos__arrows {
    display: none;
    flex-shrink: 0;
    gap: 8px;
    margin-left: 12px;
}

.upcoming-promos__arrow {
    width: 36px;
    height: 36px;
    padding: 0;
    border: 1px solid var(--color-border);
    border-radius: var(--radius-pill);
    background: var(--color-surface);
    color: var(--color-text-primary);
    font-size: 13px;
}

.upcoming-promos__arrow:hover {
    border-color: var(--color-primary);
    color: var(--color-primary);
}

.upcoming-promos__arrow[aria-disabled='true'] {
    border-color: var(--color-border);
    background: transparent;
    color: var(--color-text-muted);
    cursor: default;
}

.upcoming-promos__hide {
    flex-shrink: 0;
    width: 44px;
    height: 44px;
    margin-right: -12px;
    padding: 0;
    border: none;
    border-radius: var(--radius-pill);
    background: transparent;
    color: var(--color-text-secondary);
    font-size: 16px;
}

.upcoming-promos__hide:hover {
    color: var(--color-text-primary);
}

/* The next card is partly visible, to show that there are more. The padding keeps focus rings unclipped. */
.upcoming-promos__track {
    display: flex;
    gap: 12px;
    margin: 0 -4px;
    padding: 4px;
    list-style: none;
    overflow-x: auto;
    overscroll-behavior-x: contain;
    scroll-snap-type: x proximity;
    scroll-padding-left: 4px;
    scrollbar-width: none;
}

.upcoming-promos__track::-webkit-scrollbar {
    display: none;
}

.upcoming-promos__item {
    display: flex;
    flex: 0 0 min(78%, 280px);
    min-width: 0;
    scroll-snap-align: start;
}

.upcoming-promos__item:only-child {
    flex-basis: min(100%, 360px);
}

.promo-card {
    display: flex;
    flex-direction: column;
    width: 100%;
    min-width: 0;
    overflow: hidden;
    border: 1px solid var(--color-border);
    border-radius: var(--radius-lg);
    background: var(--color-surface);
    color: var(--color-text-primary);
    text-decoration: none;
    transition: border-color 0.15s ease, box-shadow 0.15s ease;
}

a.promo-card:hover {
    border-color: var(--color-primary);
    box-shadow: 0 4px 12px rgba(15, 23, 42, 0.08);
}

a.promo-card:focus-visible,
.upcoming-promos__see-all:focus-visible,
.upcoming-promos__arrow:focus-visible,
.upcoming-promos__hide:focus-visible {
    outline: 2px solid var(--color-primary);
    outline-offset: 2px;
}

.promo-card__media {
    display: flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
    aspect-ratio: 16 / 9;
    overflow: hidden;
    background: var(--color-primary-light);
    color: var(--color-primary);
    font-size: 32px;
}

.promo-card__image {
    display: block;
    width: 100%;
    height: 100%;
    object-fit: cover;
}

.promo-card__content {
    display: flex;
    flex: 1;
    flex-direction: column;
    gap: 4px;
    padding: var(--spacing-card);
}

.promo-card__category {
    font-size: 12px;
    font-weight: 500;
    color: var(--color-text-secondary);
}

.promo-card__title,
.promo-card__body {
    display: -webkit-box;
    overflow: hidden;
    overflow-wrap: anywhere;
    -webkit-box-orient: vertical;
    -webkit-line-clamp: 2;
    line-clamp: 2;
}

.promo-card__title {
    font-size: 15px;
    font-weight: 600;
    line-height: 1.3;
}

.promo-card__body {
    font-size: 13px;
    line-height: 1.45;
    color: var(--color-text-secondary);
}

.promo-card__cta {
    margin-top: auto;
    padding-top: 8px;
    font-size: 13px;
    font-weight: 600;
    color: var(--color-primary);
}

/* Plan upgrade: not an add-on, so it must not look like one */
.promo-card--license {
    border-color: var(--color-primary);
    background: var(--color-primary-light);
}

.promo-card--license .promo-card__media {
    background: var(--color-surface);
}

/* The upgrade text is longer than an add-on's one-line benefit */
.promo-card--license .promo-card__body {
    -webkit-line-clamp: 4;
    line-clamp: 4;
}

.promo-card--dummy {
    border-style: dashed;
}

/* Wider screens are often used with a mouse, which cannot swipe */
@media (min-width: 768px) {
    .upcoming-promos__arrows {
        display: flex;
    }

    .upcoming-promos__track {
        gap: 16px;
    }
}
</style>
