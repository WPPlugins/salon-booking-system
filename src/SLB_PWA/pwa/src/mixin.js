import axios from 'axios'
import dayjs from 'dayjs'
import customParseFormat from 'dayjs/plugin/customParseFormat'
import isBetween from 'dayjs/plugin/isBetween'
import isoWeek from 'dayjs/plugin/isoWeek'
import localizedFormat from 'dayjs/plugin/localizedFormat'

import 'dayjs/locale/en'
import 'dayjs/locale/de'
import 'dayjs/locale/es'
import 'dayjs/locale/fr'
import 'dayjs/locale/it'
import 'dayjs/locale/nl'
import 'dayjs/locale/pl'
import 'dayjs/locale/pt'
import 'dayjs/locale/ro'

dayjs.extend(customParseFormat)
dayjs.extend(isBetween)
dayjs.extend(isoWeek)
dayjs.extend(localizedFormat)

// Provide a minimal mock in dev mode so the app renders without a WordPress backend
if (process.env.NODE_ENV === 'development' && typeof window.slnPWA === 'undefined') {
    window.slnPWA = {
        api: 'http://localhost:8081/__mock_api__/',
        token: 'dev-token',
        locale: 'en_US',
        default_language: 'en',
        languages: [
            {code: 'en', name: 'English', locale: 'en_US'},
            {code: 'nl', name: 'Nederlands', locale: 'nl_NL'},
        ],
        is_pro: false,
        pro_pricing_url: 'https://www.salonbookingsystem.com/plugin-pricing-2/',
        is_shops: false,
        /** Dev: show the Smart Waitlist tab. Production sets this from the add-on. */
        waitlist_enabled: true,
        /** Dev: show SOAP notes on booking/customer screens. Production sets this from the add-on. */
        soap_notes_enabled: true,
        /** Match production: assistant filter chips only for admin + shop managers */
        can_use_assistant_filter: true,
        can_access_booking_resize_pref: true,
        can_view_promos: true,
        extensions_url: 'http://localhost:8081/wp-admin/admin.php?page=salon-extensions',
        /** Extra sample promo slides on Upcoming when featured_addon_promos is null */
        dummy_promo_cards: true,
        /** Dev mock: null shows the static promos (catalog unavailable), [] shows no add-ons */
        featured_addon_promos: [
            {
                title: 'Sample featured add-on',
                body: 'Production loads the featured store add-ons that are not installed yet.',
                href: 'https://www.salonbookingsystem.com/',
                category: 'Integrations',
            },
        ],
        /** Dev: simulates free edition license promo (prepend). Set null to hide. */
        license_upgrade_promo: {
            kind: 'free_pro',
            href: 'https://www.salonbookingsystem.com/plugin-pricing-2/',
        },
        /** Dev: AI assistant floating chat (the mock API does not answer ai/* routes). */
        ai: {
            enabled: true,
            usage: {total_remaining: 50, can_chat: true},
            speech_lang: 'en-US',
            setup_url: '',
        },
        onesignal_app_id: null,
        mock_user: {
            id: 1,
            name: 'John Smith',
            email: 'admin@salon.com',
            role: 'Administrator',
        },
        labels: {
            upcomingReservationsTitle: 'Upcoming',
            customersAddressBookTitle: 'Customers',
            upcomingReservationsNoResultLabel: 'No bookings found',
            upcomingBookingsScrollAriaLabel: 'Upcoming bookings',
            upcomingPromosSectionTitle: 'Grow your salon',
            upcomingPromosSeeAllLabel: 'See all add-ons',
            upcomingPromosHideLabel: 'Hide for 30 days',
            upcomingPromosPreviousLabel: 'Previous',
            upcomingPromosNextLabel: 'Next',
            upcomingPromoCtaLabel: 'Learn more',
            upcomingPromo1Title: 'Dynamic pricing',
            upcomingPromo1Body:
                'Offer demand-based pricing with the Dynamic Pricing add-on for Salon Booking System.',
            upcomingPromo2Title: 'SMS notifications',
            upcomingPromo2Body:
                'Send automated text reminders and cut no-shows with the right messaging add-on.',
            upcomingPromo3Title: 'Full mobile workflow',
            upcomingPromo3Body:
                'Unlock the calendar, customers, and full booking details in this app with PRO.',
            customersAddressBookNoResultLabel: 'No customers found',
            allTitle: 'All',
            label8Hours: '8h',
            label24Hours: '24h',
            label3Days: '3 days',
            label1Week: '1 week',
            deleteBookingConfirmText: 'Are you sure you want to delete this booking?',
            sessionExpiredText: 'This device is no longer connected, so the data shown may be out of date.',
            sessionExpiredReloadLabel: 'Reload',
            resizeBookingConfirmTitle: 'Change duration?',
            resizeBookingConfirmText: 'This booking will change from %s to %s (%s – %s).',
            resizeBookingConfirmButtonLabel: 'Change duration',
            resizeBookingCancelButtonLabel: 'Cancel',
            bookingConflictTitle: 'Possible conflict',
            bookingConflictText: 'Do you want to save the booking anyway?',
            bookingConflictConfirmButtonLabel: 'Save anyway',
            bookingConflictCancelButtonLabel: 'Cancel',
            availabilityOverrideTitleOne: 'This booking breaks 1 availability rule',
            availabilityOverrideTitleMany: 'This booking breaks %d availability rules',
            availabilityOverrideHistory: 'If you save, these exceptions are recorded in the booking history with your name.',
            availabilityOverrideCannotForce: "You can't save a booking that breaks these rules. Change the booking or ask an administrator.",
            availabilityOverrideBack: 'Go back and edit',
            availabilityOverrideForcedBadge: 'Saved over availability rules',
            deleteBookingButtonLabel: 'Delete Booking',
            deleteBookingGoBackLabel: 'Go back',
            goBackButtonLabel: 'Go back',
            proUpgradeModalTitle: 'PRO feature',
            proUpgradeModalMessage:
                'The calendar and customers directory are available in Salon Booking System PRO. Upgrade to unlock them in the mobile app.',
            proUpgradeModalCtaLabel: 'View PRO plans',
            proUpgradeModalCloseLabel: 'Not now',
            proUpgradeBookingDetailsMessage:
                'Opening a booking to view or edit details is available in Salon Booking System PRO. Upgrade to unlock full mobile booking management.',
            pwaLicensePromoFreeProTitle: 'Unlock Salon Booking PRO',
            pwaLicensePromoFreeProBody:
                'Payments, deposits, SMS, advanced calendar, and the full mobile app workflow — upgrade to a PRO license on our website.',
            pwaLicensePromoFreeProCta: 'View PRO plans',
            pwaLicensePromoBasicBusinessTitle: 'Upgrade to Business Plan',
            pwaLicensePromoBasicBusinessBody:
                'Your Basic plan is active. Move up to Business for more included add-ons, higher limits, and advanced features for growing salons.',
            pwaLicensePromoBasicBusinessCta: 'Compare plans',
            soapNotesTitle: 'SOAP Notes',
            soapNotesEmpty: 'No SOAP notes yet',
            soapNotesFillButton: 'Fill SOAP notes',
            soapNotesEditButton: 'Edit SOAP notes',
            soapNotesSaveButton: 'Save notes',
            soapNotesSavedLabel: 'SOAP notes saved',
            soapNotesErrorLabel: 'Could not save SOAP notes',
            soapNotesLoadError: 'Could not load SOAP notes',
            soapNotesAddPin: 'Add note',
            soapNotesClearPins: 'Clear all notes',
            soapNotesNewPin: 'New note',
            soapNotesPinPlaceholder: 'Note',
            bookingActionSoapNotes: 'SOAP notes',
            soapNotesVoiceStart: 'Speak',
            soapNotesVoiceStop: 'Stop',
            soapNotesVoiceListening: 'Listening… tap Stop when you are done',
            soapNotesVoiceUnsupported: 'Voice input is not supported in this browser. Try Chrome or Safari.',
            soapNotesVoiceDenied: 'Microphone permission was denied.',
            soapNotesVoiceNetwork: 'Voice input needs a network connection in this browser.',
            soapNotesVoiceError: 'Could not start voice input.',
            soapNotesPhotosTitle: 'Visit photos',
            soapNotesPhotosHint: 'Saved immediately — you do not need to tap Save notes',
            soapNotesTakePhoto: 'Take photo',
            soapNotesChoosePhoto: 'Choose from library',
            soapNotesPhotoCaption: 'Caption',
            soapNotesPhotoDelete: 'Delete photo',
            soapNotesPhotoUploadError: 'Could not upload photo',
            soapNotesPhotoEmpty: 'No photos yet',
            soapNotesStandingTitle: 'Standing notes',
            soapNotesStandingHint: 'Saved on this customer and shown on every visit',
            soapNotesStandingChip: 'Every visit',
            soapNotesStandingPlaceholder: 'Allergies, contraindications, ongoing plan…',
            soapNotesStandingSaved: 'Standing notes saved',
            soapNotesCopyLastVisit: 'Copy from last visit',
            soapNotesCopyLastVisitDated: 'Copy from last visit ({date})',
            soapNotesCopyHint: 'Fills this visit only. Does not copy photos or standing notes.',
            soapNotesCopyConfirm: 'Replace this visit’s SOAP notes with the notes from {date}?',
            soapNotesCopyError: 'Could not copy previous notes',
        },
    };
}

export default {
    computed: {
        axios() {
            const api = axios.create({
                baseURL: window.slnPWA.api,
                headers: {'Access-Token': window.slnPWA.token},
            });
            // The token was refused: nothing can load until the page is reloaded.
            // App.vue says so, instead of leaving old data on screen. The code is
            // checked too, as ai/* routes can pass on a 401 from the AI service.
            api.interceptors.response.use(undefined, (error) => {
                const response = error?.response;
                if (response?.status === 401 && response.data?.code === 'salon_rest_cannot_view') {
                    window.dispatchEvent(new CustomEvent('sln-session-expired'));
                }
                return Promise.reject(error);
            });
            return api;
        },
        /** Drop-in replacement for moment (Day.js). */
        moment() {
            return dayjs
        },
        locale() {
            return window.slnPWA.locale
        },
        shouldHideEmail() {
            return this.$root.settings && this.$root.settings.hide_customers_email;
        },
        shouldHidePhone() {
            return this.$root.settings && this.$root.settings.hide_customers_phone;
        },
        /** Administrator and shop manager (shop_manager / sln_shop_manager) — see SLB_PWA Plugin.php */
        canUseAssistantFilter() {
            return !!window.slnPWA?.can_use_assistant_filter;
        },
        /** Administrator + shop_manager / sln_shop_manager — Profile “disable drag resize” */
        canAccessBookingResizePref() {
            return !!window.slnPWA?.can_access_booking_resize_pref;
        },
        /** No-show controls in PWA calendar/upcoming are PRO-only (no separate setting). */
        canUsePwaNoShowControl() {
            return window.slnPWA?.is_pro === true;
        },
    },
    methods: {
        /** Map WordPress-style locale (e.g. en_US) to Day.js locale id. */
        dayjsLocale(wpLocale) {
            if (!wpLocale) {
                return 'en';
            }
            const s = String(wpLocale).split('_')[0].split('-')[0].toLowerCase();
            return s || 'en';
        },
        dateFormat(date, dateFormat) {

            var format = this.$root.settings.date_format ? this.$root.settings.date_format.js_format : null;

            if (!format) {
                return date
            }

            var momentJsFormat = format
                                    .replace('dd', 'DD')
                                    .replace('M', 'MMM')
                                    .replace('mm', 'MM')
                                    .replace('yyyy', 'YYYY')

            return dayjs(date).format(dateFormat ? dateFormat : momentJsFormat)
        },
        timeFormat(time) {
            return dayjs(time, 'HH:mm').format(this.getTimeFormat())
        },
        getTimeFormat() {

            var format = this.$root.settings.time_format ? this.$root.settings.time_format.js_format : null;

            if (!format) {
                return
            }

            var momentJsFormat = format.indexOf('p') > -1 ?
                                    format
                                        .replace('H', 'hh')
                                        .replace('p', 'a')
                                        .replace('ii', 'mm')
                                    :
                                    format
                                        .replace('hh', 'HH')
                                        .replace('ii', 'mm')

            return momentJsFormat
        },
        getQueryParams() {
            let query = window.location.search
            query = query.replace('?', '')
            let paramsList = query.split('&').map(i => ({key: i.split('=')[0], value: i.split('=')[1]}))
            let params = {};
            paramsList.forEach(i => {
                params[i.key] = i.value
            })
            return params;
        },
        getLabel(key) {
            return window.slnPWA.labels[key];
        },
        getDisplayEmail(email) {
            return this.shouldHideEmail ? '***@***' : email;
        },
        getDisplayPhone(phone) {
            return this.shouldHidePhone ? '*******' : phone;
        },
        /** National number from a booking or customer API object. */
        getBookingPhoneNumber(source) {
            if (!source || typeof source !== 'object') {
                return '';
            }
            if (source.customer_phone !== undefined && source.customer_phone !== null) {
                return String(source.customer_phone);
            }
            if (source.phone !== undefined && source.phone !== null) {
                return String(source.phone);
            }
            return '';
        },
        /** Dial prefix from a booking or customer API object. */
        getBookingPhoneCountryCode(source) {
            if (!source || typeof source !== 'object') {
                return '';
            }
            return source.customer_phone_country_code || source.phone_country_code || '';
        },
    },
}
