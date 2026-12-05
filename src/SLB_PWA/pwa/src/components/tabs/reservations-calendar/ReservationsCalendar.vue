<template>
  <div class="reservations-calendar">
    <!-- Toast container for error notifications -->
    <b-toaster name="b-toaster-top-center" class="toast-container-custom"></b-toaster>
    
    <div class="calendar-header">
      <h1 class="screen-title">
        {{ this.getLabel("reservationsCalendarTitle") }}
        <span v-if="isShopsEnabled && shop && shop.name" class="screen-subtitle"> - {{ shop.name }}</span>
        <span v-else-if="isShopsEnabled && !shop" class="screen-subtitle screen-subtitle--warning"> - No shop selected</span>
      </h1>
    </div>

    <SearchInput
      v-model="search"
      @search="handleSearch"
    />

    <WeekStrip
      v-model="date"
      :availability-stats="availabilityStats"
      @month-year-update="handleMonthYear"
      @expand="showCalendarSheet = true"
    />

    <CalendarBottomSheet
      :show="showCalendarSheet"
      v-model="date"
      :availability-stats="availabilityStats"
      :is-loading="isLoadingTimeslots || !attendantsLoaded"
      @month-year-update="handleMonthYear"
      @close="showCalendarSheet = false"
    />

    <AssistantFilterChips
      v-if="canUseAssistantFilter && calendarAttendants.length > 0"
      v-model="filterAttendant"
      :assistants="calendarAttendants"
    />

    <SlotsHeadline
      :date="date"
      :settings="$root.settings"
      :attendants="attendants"
      v-model:is-attendant-view="isAttendantView"
    />

    <div class="slots" :class="{ 'slots--assistants': isAttendantView }" ref="slotsContainer">

      <!-- Skeleton Loader -->
      <div v-if="isLoading" class="skeleton-loader">
        <div v-for="col in (isAttendantView ? 2 : 1)" :key="'skeleton-col-' + col" class="skeleton-column"></div>
      </div>

      <div v-else-if="isReadyToRender" class="slots-inner">
        <TimeAxis
          :timeslots="timeslots"
          :slot-height="slotHeight"
          :time-format-new="timeFormatNew"
        />
        <div
          class="slots-content"
          ref="dragScrollContainer"
          v-on="dragHandlers"
        >
          <!--with-->
          <template v-if="isAttendantView">
            <AttendantsList
              v-if="attendantsLoaded"
              :attendants="sortedAttendants"
              :column-widths="columnWidths"
              :column-gap="attendantColumnGap"
              :is-hidden="!shouldShowAttendants"
              :booking-counts-by-attendant-id="assistantDayBookingCounts"
            />

            <div class="bookings-canvas" :style="canvasStyle">
              <AttendantTimeSlots
                ref="attendantTimeSlots"
                v-if="sortedAttendants.length > 0 && timeslots.length > 0"
                :sorted-attendants="sortedAttendants"
                :timeslots="timeslots"
                :column-widths="columnWidths"
                :slot-height="slotHeight"
                :selected-slots="selectedTimeSlots"
                :processed-bookings="processedBookings"
                :availability-intervals="availabilityIntervals"
                v-model:lockedTimeslots="lockedTimeslots"
                @lock="handleAttendantLock"
                @unlock="handleAttendantUnlock"
                @slot-processing="setSlotProcessing"
                :date="date"
                :shop="shop"
                @add="addBookingForAttendant"
              />
              <!-- Bookings display -->
              <template v-for="booking in processedBookings"
                        :key="booking.id + (booking._serviceTime?.start || '')">
                <BookingCard
                  v-if="booking._assistantId"
                  ref="bookingCard"
                  :booking="booking"
                  :style="getBookingStyle(booking)"
                  :class="{ 'booking-card--default-duration': booking._isDefaultDuration }"
                  :is-saving="savingBookingIds.has(booking.id)"
                  :max-duration-minutes="getMaxDurationForBooking(booking)"
                  :px-per-minute="pxPerMinute"
                  @deleteItem="deleteItem"
                  @showDetails="showDetails"
                  @booking-status-changed="handleBookingStatusChanged"
                  @viewCustomerProfile="viewCustomerProfile"
                  @resize-start="handleResizeStart"
                  @resize-update="handleResizeUpdate"
                  @resize-end="handleResizeEnd"
                />
              </template>
            </div>
          </template>
          <!--without-->
          <template v-else>
            <div class="bookings-canvas" :style="canvasStyle">

              <TimeSlots
                :timeslots="timeslots"
                :slot-style="getTimeSlotLineStyle"
                :is-locked="isSlotLocked"
                :is-system-locked="isSystemLocked"
                :is-manual-locked="isManualLocked"
                :is-processing="(start, end) => slotProcessing[`${start}-${end}`]"
                :active-index="activeSlotIndex"
                @toggle="toggleSlotActions"
              >
                <template #actions="{ timeSlot, slotIndex }">
                  <SlotActions
                    :time-slot="timeSlot"
                    :index="slotIndex"
                    :timeslots="timeslots"
                    :is-locked="isSlotLocked"
                    :is-available="isAvailable"
                    :is-system-locked="isSystemLocked"
                    :is-schedule-locked="isSlotLocked"
                    :is-manual-locked="isManualLocked"
                    :is-disabled="slotProcessing[`${timeSlot}-${timeslots[slotIndex+1]}`]"
                    :has-overlapping="hasOverlappingBookings"
                    :date="date"
                    :shop="shop"
                    @add="addBooking"
                    @lock="handleSlotLock"
                    @unlock="handleSlotUnlock"
                    @update-processing="updateSlotProcessing"
                  />
                </template>
              </TimeSlots>

              <template v-for="booking in filteredCalendarBookings" :key="booking.id">
                <BookingCard
                  ref="bookingCard"
                  :booking="booking"
                  :style="getBookingStyle(booking)"
                  :is-saving="savingBookingIds.has(booking.id)"
                  :max-duration-minutes="getMaxDurationForBooking(booking)"
                  :px-per-minute="pxPerMinute"
                  @deleteItem="deleteItem"
                  @showDetails="showDetails"
                  @viewCustomerProfile="viewCustomerProfile"
                  @booking-status-changed="handleBookingStatusChanged"
                  @resize-start="handleResizeStart"
                  @resize-update="handleResizeUpdate"
                  @resize-end="handleResizeEnd"
                />
              </template>
            </div>
          </template>
        </div>

        <div v-if="showCurrentTimeLine"
             class="current-time-line"
             :style="{ top: currentTimeLinePosition + 'px' }"
        />
      </div>

      <span v-else>{{ this.getLabel("noResultTimeslotsLabel") }}</span>
    </div>

    <ConfirmModal
      v-model="resizeConfirm.visible"
      :title="getLabel('resizeBookingConfirmTitle') || 'Change duration?'"
      :message="resizeConfirm.message"
      :confirm-label="getLabel('resizeBookingConfirmButtonLabel') || 'Change duration'"
      :cancel-label="getLabel('resizeBookingCancelButtonLabel') || 'Cancel'"
      @confirm="resolveResizeConfirm(true)"
      @cancel="resolveResizeConfirm(false)"
    />

    <AvailabilityOverrideModal
      v-model="bookingConflictConfirm.visible"
      :violations="bookingConflictConfirm.violations"
      :summary="bookingConflictConfirm.summary"
      :can-force="bookingConflictConfirm.canForce"
      @confirm="resolveBookingConflictConfirm(true)"
      @cancel="resolveBookingConflictConfirm(false)"
    />

  </div>
</template>

<script>
import AssistantFilterChips from '../../AssistantFilterChips.vue';
import { assistantIdsWithBookings, isAssistantBusyNow } from '@/utils/assistantFilterBusy';
import TimeAxis from './TimeAxis.vue';
import AttendantsList from './AttendantsList.vue';
import TimeSlots from './TimeSlots.vue';
import SlotActions from './SlotActions.vue';
import SlotsHeadline from './SlotsHeadline.vue';
import SearchInput from './SearchInput.vue';
import WeekStrip from './WeekStrip.vue';
import CalendarBottomSheet from './CalendarBottomSheet.vue';
import BookingCard from "./BookingCard.vue";
import AttendantTimeSlots from './AttendantTimeSlots.vue';
import ConfirmModal from '../../ConfirmModal.vue';
import AvailabilityOverrideModal from '../../AvailabilityOverrideModal.vue';
import mixins from '@/mixin';
import { bookingConflictMixin } from '@/utils/bookingConflicts';

// Debug flag - set to false in production
const DEBUG = process.env.NODE_ENV === 'development';

export default {
  name: "ReservationsCalendar",
  mixins: [mixins, bookingConflictMixin],
  components: {
    AssistantFilterChips,
    TimeAxis,
    AttendantsList,
    TimeSlots,
    SlotActions,
    SlotsHeadline,
    SearchInput,
    WeekStrip,
    CalendarBottomSheet,
    BookingCard,
    AttendantTimeSlots,
    ConfirmModal,
    AvailabilityOverrideModal,
  },
  props: {
    modelValue: {
      type: Date,
      default: () => new Date()
    },
    shop: {
      default: function () {
        return {};
      },
    },
  },
  data() {
    return {
      // In-app resize confirmation (native confirm() is blocked in some WebViews)
      resizeConfirm: { visible: false, message: '', resolve: null },
      // calendar data
      timeslots: [],
      lockedTimeslots: [],
      availabilityStats: [],
      bookingsList: [],
      availabilityIntervals: {},

      // UI state
      search: "",
      activeSlotIndex: -1,
      currentTimeLinePosition: 0,
      showCurrentTimeLine: true,
      showCalendarSheet: false,

      // loading states
      isLoadingTimeslots: false,
      isLoadingCalendar: false,
      isLoading: false,
      // Bumped by every loadAllData(): an older load must not end the newer one's loading state
      loadSeq: 0,

      // layout configuration
      slotHeight: 110,
      cardWidth: 245,
      gap: 0,

      // drag handling
      isDragging: false,
      wasRecentlyDragging: false,
      possibleDrag: false,
      startX: 0,
      startY: 0,
      scrollLeft: 0,

      // timeouts and intervals
      updateIntervalId: null,
      timelineIntervalId: null,
      
      // axios abort controllers (for request cancellation in Axios 1.x)
      abortControllers: {},

      // caching
      cachedSettings: null,
      cachedTimeslots: null,
      cachedTimeslotsShopId: null,

      // attendants
      isAttendantView: localStorage.getItem('isAttendantView') === 'true' || false,
      attendantColumnWidth: 245,
      attendantColumnGap: 8,
      attendants: [],
      attendantsLoaded: false,
      timeFormatNew: 'simple',
      filterAttendant: '',
      /** id -> image_url from GET assistants (same as Upcoming — filter chip thumbnails) */
      assistantImagesById: {},
      assistantFilterList: [],
      busyNowTick: 0,

      // slot data
      slotProcessingStates: new Map(),
      slotProcessing: {},
      selectedTimeSlots: [],
      
      // resize handling
      resizingBookingId: null,
      tempDurations: {},
      originalBookingStates: {}, // Store original state for revert
      savingBookingIds: new Set(), // Track which bookings are being saved

      END_OF_DAY: '24:00',
      MINUTES_IN_DAY: 1440
    };
  },
  computed: {
    isShopsEnabled() {
      return window.slnPWA?.is_shops || false;
    },
    pxPerMinute() {
      // Calculate pixels per minute based on slot height and slot step
      // This ensures consistency between parent and child calculations
      return this.slotHeight / this.calcSlotStep();
    },
    dragHandlers() {
      return {
        mousedown: this.onMouseDown,
        mousemove: this.onMouseMove,
        mouseup: this.onMouseUp,
        mouseleave: this.onMouseLeave,
        touchstart: this.onTouchStart,
        touchmove: this.onTouchMove,
        touchend: this.onTouchEnd
      }
    },
    date: {
      get() {
        return this.modelValue;
      },
      set(value) {
        this.$emit('update:modelValue', value);
      }
    },
    canvasWidth() {
      return this.$refs.dragScrollContainer?.clientWidth ?? 500;
    },
    canvasHeight() {
      return this.timeslots.length * this.slotHeight;
    },
    canvasStyle() {
      if (this.isAttendantView) {
        const totalWidth = this.sortedAttendants.reduce((sum, attendant, index) => {
          const width = this.columnWidths?.[attendant.id] ?? this.attendantColumnWidth;
          const gap = (index < this.sortedAttendants.length - 1) ? this.attendantColumnGap : 0;
          return sum + width + gap;
        }, 0);

        return {
          height: `${this.canvasHeight}px`,
          width: `${totalWidth}px`,
          minWidth: `${totalWidth}px`
        };
      }

      const dynamicWidth = Math.max(
        this.bookingsList.length * (this.cardWidth + this.gap),
        this.canvasWidth
      );

      return {
        height: `${this.canvasHeight}px`,
        width: `${dynamicWidth}px`,
        minWidth: 'calc(100% + 245px)'
      };
    },
    processedBookings() {
      if (!this.isAttendantView) {
        return [...this.bookingsList];
      }
      return this.bookingsList.flatMap(booking => {
        if (!booking.services || booking.services.length === 0) {
          return [{
            ...booking,
            _serviceTime: {
              start: booking.time,
              end: this.calculateEndTime(booking.time, this.getDefaultDuration(booking))
            },
            _assistantId: 0,
            _isDefaultDuration: true
          }];
        }
        const servicesByAssistant = booking.services.reduce((acc, service) => {
          const rawId = service.assistant_id;
          const assistantIds = Array.isArray(rawId) ? rawId : [rawId || 0];
          assistantIds.forEach(assistantId => {
            if (!acc[assistantId]) {
              acc[assistantId] = [];
            }
            acc[assistantId].push(service);
          });
          return acc;
        }, {});
        return Object.entries(servicesByAssistant).map(([assistantId, services]) => {
          const sortedServices = [...services].sort((a, b) => {
            const aStart = this.getMinutes(a.start_at || booking.time);
            const bStart = this.getMinutes(b.start_at || booking.time);
            return aStart - bStart;
          });
          const firstService = sortedServices[0];
          const latestEndService = sortedServices.reduce((latest, s) => {
            return this.getMinutes(s.end_at || '00:00') > this.getMinutes(latest.end_at || '00:00') ? s : latest;
          }, sortedServices[0]);
          const latestEnd = latestEndService.end_at
            || this.calculateEndTime(latestEndService.start_at || booking.time, this.getDefaultDuration(booking));
          return {
            ...booking,
            services: sortedServices,
            _serviceTime: {
              start: firstService.start_at || booking.time,
              end: latestEnd
            },
            _assistantId: parseInt(assistantId),
            _isDefaultDuration: !latestEndService.end_at
          };
        });
      });
    },
    sortedAttendants() {
      if (!Array.isArray(this.attendants) || this.attendants.length === 0) return [];
      
      // Simply return attendants in the order received from API
      // The API already returns them sorted by plugin settings (_sln_attendant_order)
      return this.attendants;
    },
    /**
     * Unique booking count per assistant for the visible calendar day (bookingsList is day-scoped).
     */
    assistantDayBookingCounts() {
      const sets = {};
      this.sortedAttendants.forEach((a) => {
        sets[a.id] = new Set();
      });
      this.processedBookings.forEach((b) => {
        const aid = b._assistantId;
        if (b.id != null && sets[aid]) {
          sets[aid].add(b.id);
        }
      });
      const counts = {};
      this.sortedAttendants.forEach((a) => {
        counts[a.id] = sets[a.id].size;
      });
      return counts;
    },
    shouldShowAttendants() {
      return this.isAttendantView && this.attendants && this.attendants.length > 0;
    },
    columnWidths() {
      if (!this.isAttendantView) return {};

      const widths = {};
      this.sortedAttendants.forEach((attendant) => {
        const timeSlotMap = new Map();
        const attendantBookings = this.processedBookings.filter(b => b._assistantId === attendant.id);

        attendantBookings.forEach(booking => {
          if (!booking._serviceTime) return;
          const startTime = this.getMinutes(booking._serviceTime.start);
          const realDuration = this.getMinutes(booking._serviceTime.end) - startTime;
          const displayDuration = this.getDisplayDuration(booking, realDuration);
          const endTime = startTime + displayDuration;

          for (let time = startTime; time < endTime; time++) {
            const currentCount = timeSlotMap.get(time) || 0;
            timeSlotMap.set(time, currentCount + 1);
          }
        });

        const maxConcurrent = timeSlotMap.size > 0 ? Math.max(...timeSlotMap.values()) : 1;
        widths[attendant.id] = (this.cardWidth * maxConcurrent) + (this.attendantColumnGap * (maxConcurrent - 1));

      });

      return widths;
    },
    isReadyToRender() {
      if (this.isAttendantView) {
        if (!this.attendantsLoaded) {
          return false;
        }

        if (this.attendants.length === 0) {
          return false;
        }

        if (!this.availabilityIntervals ||
          Object.keys(this.availabilityIntervals).length === 0) {
          return false;
        }
      }

      return !this.isLoadingTimeslots &&
        this.attendantsLoaded &&
        this.timeslots.length > 0;
    },
    validatedHolidayRule() {
      return (rule) => {
        if (!rule || typeof rule !== 'object') return false;
        if (!rule.from_date || !rule.to_date) return false;
        if (!rule.from_time || !rule.to_time) return false;

        return this.moment(rule.from_date, 'YYYY-MM-DD').isValid() &&
          this.moment(rule.to_date, 'YYYY-MM-DD').isValid() &&
          /^([0-1]?[0-9]|2[0-3]):[0-5][0-9]$/.test(rule.from_time) &&
          /^([0-1]?[0-9]|2[0-3]):[0-5][0-9]$/.test(rule.to_time);
      };
    },
    isShopsEnabled() {
      return !!(window?.slnPWA?.is_shops);
    },
    selectedShopId() {
      return this.shop?.id || null;
    },
    /** Same behaviour as Upcoming filter strip: all shop assistants + filterable/busy flags */
    calendarAttendants() {
      void this.busyNowTick;
      if (!this.canUseAssistantFilter) return [];
      const allRow = {
        id: '',
        name: this.getLabel('allTitle') || 'All',
        imageUrl: '',
        filterable: true,
        busyNow: false,
      };
      const bookings = this.bookingsList || [];
      const withBookings = assistantIdsWithBookings(bookings);
      const nowMs = Date.now();

      const byId = new Map();
      (this.assistantFilterList || []).forEach((a) => {
        const idNum = Number(a.id);
        if (!Number.isFinite(idNum) || idNum <= 0) return;
        byId.set(idNum, {
          id: idNum,
          name: a.name || '',
          image_url: typeof a.image_url === 'string' ? a.image_url.trim() : '',
        });
      });
      bookings.forEach((b) => {
        (b.services || []).forEach((s) => {
          const idNum = Number(s.assistant_id);
          if (!Number.isFinite(idNum) || idNum <= 0) return;
          if (!byId.has(idNum)) {
            byId.set(idNum, {
              id: idNum,
              name: s.assistant_name || ('#' + idNum),
              image_url: '',
            });
          }
        });
      });

      const apiOrder = (this.assistantFilterList || [])
        .map((a) => Number(a.id))
        .filter((n) => Number.isFinite(n) && n > 0);
      const extraIds = [...byId.keys()]
        .filter((id) => !apiOrder.includes(id))
        .sort((a, b) => String(byId.get(a).name || '').localeCompare(String(byId.get(b).name || ''), undefined, { sensitivity: 'base' }));
      const orderedIds = [...apiOrder.filter((id) => byId.has(id)), ...extraIds];

      if (orderedIds.length === 0) return [];

      const rows = orderedIds.map((id) => {
        const raw = byId.get(id);
        const fromMap = (this.assistantImagesById[id] || '').trim();
        const imageUrl = fromMap || raw.image_url || '';
        return {
          id,
          name: raw.name,
          imageUrl,
          filterable: withBookings.has(id),
          busyNow: isAssistantBusyNow(bookings, id, nowMs, this.moment),
        };
      });

      return [allRow, ...rows];
    },
    filteredCalendarBookings() {
      if (!this.canUseAssistantFilter || !this.filterAttendant) return this.bookingsList;
      return this.bookingsList.filter(booking =>
        (booking.services || []).some(s => String(s.assistant_id) === String(this.filterAttendant))
      );
    },
    /** O(1) slot flags; rebuilt when deps change (not per render). */
    calendarSlotLookups() {
      return this.computeCalendarSlotMaps();
    },
  },
  watch: {
    shop: {
      handler(newVal, oldVal) {
        if (newVal?.id !== oldVal?.id) {
          // Clear cache when shop changes
          this.cachedSettings = null;
          this.cachedTimeslots = null;
          this.cachedTimeslotsShopId = null;
          this.activeSlotIndex = -1;
          this.bookingsList = [];
          this.loadAllData();
        }
      },
      deep: true
    },
    bookingsList: {
      handler() {
        this.ensureBookingTimesInTimeslots();
        this.arrangeBookings();
      },
      deep: true,
    },
    "$root.settings": {
      handler(newSettings) {
        if (newSettings?.attendant_enabled) {
          this.loadAttendants();
        } else {
          this.attendantsLoaded = true;
          this.isAttendantView = false;
        }
        this.timeFormatNew = newSettings?.time_format.js_format === 'H:iip' ? 'am' : 'simple';
        this.dateFormat = newSettings?.date_format || 'YYYY-MM-DD';
      },
      deep: true
    },
    isAttendantView(newValue) {
      localStorage.setItem('isAttendantView', newValue);
      this.loadAllData();
    },
    date(newVal, oldVal) {
      if (newVal.getTime() !== oldVal?.getTime()) {
        this.filterAttendant = '';
        // Never show the previous day's bookings under the new date
        this.bookingsList = [];
        this.loadAllData();
      }
    },
    availabilityIntervals: {
      handler() {
        this.ensureBookingTimesInTimeslots();
      },
      deep: true,
    },
    timeslots: {
      handler() {
        this.ensureBookingTimesInTimeslots();
      },
      deep: true,
    },
  },
  mounted() {
    this.loadAllData();

    this._calendarResetHandler = () => this.loadAllData();
    window.addEventListener('sln-calendar-cache-cleared', this._calendarResetHandler);

    this.updateIntervalId = setInterval(() => this.update(), 60000);
    this.timelineIntervalId = setInterval(() => {
      this.updateCurrentTimeLinePosition();
    }, 60000);
    this.busyNowIntervalId = setInterval(() => {
      this.busyNowTick = Date.now();
    }, 30000);

    this.$nextTick(() => {
      this.updateCurrentTimeLinePosition();
      const container = this.$refs.dragScrollContainer;
      if (container) {
        container.addEventListener("touchmove", this.onTouchMove, {passive: false});
      }
    });

    if (this.$refs.slotsContainer) {
      this.$refs.slotsContainer.addEventListener("click", (e) => {
        if (e.target === this.$refs.slotsContainer) {
          this.handleOutsideClick();
        }
      });
    }
  },
  beforeUnmount() {
    window.removeEventListener('sln-calendar-cache-cleared', this._calendarResetHandler);

    // Clear both intervals to prevent memory leaks
    if (this.updateIntervalId) clearInterval(this.updateIntervalId);
    if (this.timelineIntervalId) clearInterval(this.timelineIntervalId);
    if (this.busyNowIntervalId) clearInterval(this.busyNowIntervalId);
    
    // Cancel all pending API requests (Axios 1.x uses AbortController)
    Object.values(this.abortControllers).forEach(controller => {
      if (controller && controller.abort) {
        controller.abort();
      }
    });
    this.abortControllers = {};
    
    const container = this.$refs.dragScrollContainer;
    if (container) {
      container.removeEventListener("touchmove", this.onTouchMove);
    }
    if (this.$refs.slotsContainer) {
      this.$refs.slotsContainer.removeEventListener("click", this.handleOutsideClick);
    }
  },
  methods: {
    fetchAssistantThumbs() {
      if (!this.canUseAssistantFilter) {
        return Promise.resolve();
      }
      const params = {
        per_page: -1,
        orderby: 'order',
        order: 'asc',
      };
      if (this.isShopsEnabled && this.shop && this.shop.id) {
        params.shop = this.shop.id;
      }
      return this.axios
        .get('assistants', { params })
        .then((response) => {
          const items = response.data.items || [];
          this.assistantFilterList = items;
          const map = { ...this.assistantImagesById };
          items.forEach((a) => {
            const idNum = Number(a.id);
            if (!Number.isFinite(idNum) || idNum <= 0) return;
            const url = typeof a.image_url === 'string' ? a.image_url.trim() : '';
            if (url) {
              map[idNum] = url;
            }
          });
          this.assistantImagesById = map;
        })
        .catch(() => { /* keep previous map */ });
    },
    enrichAssistantThumbsForBookings(bookings) {
      if (!this.canUseAssistantFilter || !Array.isArray(bookings) || !bookings.length) {
        return Promise.resolve();
      }
      const ids = new Set();
      bookings.forEach((b) => {
        (b.services || []).forEach((s) => {
          const aid = s.assistant_id;
          if (typeof aid !== 'number' && typeof aid !== 'string') return;
          const idNum = Number(aid);
          if (!Number.isFinite(idNum) || idNum <= 0) return;
          const have = (this.assistantImagesById[idNum] || '').trim()
            || (s.assistant_image_url || '').trim();
          if (!have) {
            ids.add(idNum);
          }
        });
      });
      if (!ids.size) {
        return Promise.resolve();
      }
      return Promise.all(
        [...ids].map((id) =>
          this.axios
            .get(`assistants/${id}`)
            .then((r) => {
              const item = r.data?.items?.[0];
              const url = item?.image_url && String(item.image_url).trim();
              return url ? { id, url } : null;
            })
            .catch(() => null)
        )
      ).then((rows) => {
        const next = { ...this.assistantImagesById };
        rows.forEach((row) => {
          if (row) {
            next[row.id] = row.url;
          }
        });
        this.assistantImagesById = next;
      });
    },
    loadAllData() {
      const seq = ++this.loadSeq;
      const isCurrent = () => seq === this.loadSeq;
      // A refresh started for the previous day or shop must not fill the list again
      this.abortControllers.bookings?.abort();
      this.isLoading = true;

      const startTime = performance.now();
      if (process.env.NODE_ENV === 'development') {
        console.log('📊 Calendar load started');
      }

      const loadSettings = () => {
        if (this.cachedSettings && this.cachedSettings.shopId === (this.shop?.id || null)) {
          this.$root.settings = this.cachedSettings.data;
          return Promise.resolve({ data: { settings: this.cachedSettings.data } });
        }

        const shopId = this.shop?.id || null;
        const params = shopId ? { shop: shopId } : {};

        return this.axios.get('app/settings', { params }).then(response => {
          if (response.data?.settings) {
            this.$root.settings = response.data.settings;
            this.cachedSettings = {
              shopId: shopId,
              data: response.data.settings
            };
          }
          return response;
        });
      };

      const d = this.date;
      const y = d.getFullYear();
      const m = d.getMonth();
      const firstDate = new Date(y, m, 1);
      const lastDate = new Date(y, m + 1, 0);

      // Month strip dots — non-blocking for grid render
      this.loadAvailabilityStats(firstDate, lastDate).catch(err => {
        console.warn('Availability stats load failed:', err);
      });

      // Timeslots must resolve before availability/intervals (POST uses first grid time).
      const waveA = [loadSettings(), this.loadTimeslots()];

      Promise.all(waveA)
        .then(() => {
          if (!isCurrent()) return;
          const waveB = [
            this.loadBookingsList(),
            this.loadAvailabilityIntervals(),
            this.loadLockedTimeslots(),
          ];
          return Promise.all(waveB);
        })
        .then(() => {
          if (!isCurrent()) return;
          const followUp = [];
          if (this.isAttendantView && this.$root.settings?.attendant_enabled && !this.attendantsLoaded) {
            followUp.push(this.loadAttendants());
          }
          return followUp.length ? Promise.all(followUp) : Promise.resolve();
        })
        .then(() => {
          if (!isCurrent()) return;
          this.ensureBookingTimesInTimeslots();
          this.$nextTick(() => {
            this.arrangeBookings();
            if (process.env.NODE_ENV === 'development') {
              const duration = Math.round(performance.now() - startTime);
              console.log(`📊 Calendar loaded in ${duration}ms`);
            }
          });
        })
        .catch(error => {
          console.error('Error loading calendar data:', error);
        })
        .finally(() => {
          if (isCurrent()) {
            this.isLoading = false;
          }
        });
    },
    ensureBookingTimesInTimeslots() {
      if (!this.bookingsList.length || !this.timeslots.length) return;
      const intervals = this.availabilityIntervals;
      if (!intervals || !Object.keys(intervals).length) return;

      const ts = [...this.timeslots];
      let changed = false;
      this.bookingsList.forEach(booking => {
        const bookingTime = booking.time;
        if (bookingTime && !ts.includes(bookingTime) && ts.length && bookingTime < ts[0]) {
          ts.unshift(bookingTime);
          changed = true;
        }
      });
      if (!changed) return;
      this.timeslots = ts;
      if (this.cachedTimeslotsShopId === (this.shop?.id || null)) {
        this.cachedTimeslots = ts;
      }
    },
    /**
     * Precompute per-timeslot flags once per reactive update (avoids O(n) scans each render).
     */
    computeCalendarSlotMaps() {
      const slotLocked = {};
      const available = {};
      const systemLocked = {};
      const manualLocked = {};
      const timeslots = this.timeslots || [];
      const intervalsEmpty = !this.availabilityIntervals || !Object.keys(this.availabilityIntervals).length;

      if (!timeslots.length) {
        return { slotLocked, available, systemLocked, manualLocked };
      }

      const dateStr = this.moment(this.date).format('YYYY-MM-DD');
      const currentDate = this.moment(dateStr, 'YYYY-MM-DD');
      const weekday = currentDate.day() + 1;
      const settings = this.$root.settings || {};
      const holidays = settings.holidays || [];
      const availabilities = settings.availabilities || [];
      const lockedTimeslots = this.lockedTimeslots || [];
      const availabilityStats = this.availabilityStats || [];
      const workTimes = this.availabilityIntervals?.workTimes || {};
      const times = this.availabilityIntervals?.times || {};
      const allowed = Object.keys(workTimes).length ? workTimes : times;

      for (const currentSlot of timeslots) {
        const slotMin = this.timeToMinutes(currentSlot);
        const slotStartMin = this.timeToMinutes(this.normalizeTime(currentSlot));

        // --- isSystemLocked (template: needs intervals + day/shift rules) ---
        let sys = false;
        try {
          if (!intervalsEmpty) {
            if (settings.available_days?.[weekday] != 1) {
              sys = true;
            } else if (availabilities.length) {
              const rule = availabilities.find(availabilityRule => availabilityRule.days?.[weekday] == 1);
              if (!rule) {
                sys = true;
              } else {
                const inShift = rule.shifts?.some(shift => {
                  if (shift.disabled) return false;
                  const fromMinutes = this.timeToMinutes(shift.from);
                  const toMinutes = this.timeToMinutes(shift.to);
                  return slotMin >= fromMinutes && slotMin < toMinutes;
                });
                sys = !inShift;
              }
            }
          }
        } catch (e) {
          console.error('error isSystemLocked:', e);
          sys = true;
        }
        systemLocked[currentSlot] = sys;

        // --- isManualLocked ---
        const isLockedByRule = lockedTimeslots.some(lockRule => {
          if (lockRule.assistant_id != null) return false;
          const fromDate = this.moment(lockRule.from_date, 'YYYY-MM-DD');
          const toDate = this.moment(lockRule.to_date, 'YYYY-MM-DD');
          if (!currentDate.isBetween(fromDate, toDate, 'day', '[]')) return false;
          const lockStartMin = this.timeToMinutes(this.normalizeTime(lockRule.from_time));
          const lockEndMin = this.timeToMinutes(this.normalizeTime(lockRule.to_time));
          if (fromDate.isSame(toDate, 'day')) {
            return slotStartMin >= lockStartMin && slotStartMin < lockEndMin;
          }
          if (currentDate.isSame(fromDate, 'day')) {
            return slotStartMin >= lockStartMin;
          }
          if (currentDate.isSame(toDate, 'day')) {
            return slotStartMin < lockEndMin;
          }
          return true;
        });
        const isLockedByHolidayManual = holidays.some(holiday => {
          if (!holiday.from_date || !holiday.to_date) return false;
          const from = this.moment(holiday.from_date, 'YYYY-MM-DD');
          const to = this.moment(holiday.to_date, 'YYYY-MM-DD');
          if (!currentDate.isBetween(from, to, 'day', '[]')) return false;
          if (from.isSame(to, 'day')) {
            return slotStartMin >= this.timeToMinutes(holiday.from_time) &&
              slotStartMin < this.timeToMinutes(holiday.to_time);
          }
          if (currentDate.isSame(from, 'day')) {
            return slotStartMin >= this.timeToMinutes(holiday.from_time);
          }
          if (currentDate.isSame(to, 'day')) {
            return slotStartMin < this.timeToMinutes(holiday.to_time);
          }
          return true;
        });
        manualLocked[currentSlot] = isLockedByRule || isLockedByHolidayManual;

        // --- isSlotLocked ---
        let sl = false;
        try {
          if (!intervalsEmpty) {
            if (settings.available_days?.[weekday] === false) {
              sl = true;
            } else {
              const period = holidays.find(holiday => {
                if (!holiday.from_date || !holiday.to_date) return false;
                const from = this.moment(holiday.from_date, 'YYYY-MM-DD');
                const to = this.moment(holiday.to_date, 'YYYY-MM-DD');
                if (!currentDate.isBetween(from, to, 'day', '[]')) return false;
                if (from.isSame(to, 'day')) {
                  return slotMin >= this.timeToMinutes(holiday.from_time)
                    && slotMin < this.timeToMinutes(holiday.to_time);
                }
                if (currentDate.isSame(from, 'day')) {
                  return slotMin >= this.timeToMinutes(holiday.from_time);
                }
                if (currentDate.isSame(to, 'day')) {
                  return slotMin < this.timeToMinutes(holiday.to_time);
                }
                return true;
              });
              if (period) {
                sl = true;
              } else {
                const daily = lockedTimeslots.find(lockRule => {
                  if (lockRule.assistant_id != null) return false;
                  return lockRule.from_date === dateStr
                    && lockRule.to_date === dateStr
                    && slotMin >= this.timeToMinutes(this.normalizeTime(lockRule.from_time))
                    && slotMin < this.timeToMinutes(this.normalizeTime(lockRule.to_time));
                });
                if (daily) {
                  sl = true;
                } else {
                  const manualLock = lockedTimeslots.find(lockRule => {
                    const from = this.moment(lockRule.from_date, 'YYYY-MM-DD');
                    const to = this.moment(lockRule.to_date, 'YYYY-MM-DD');
                    if (!currentDate.isBetween(from, to, 'day', '[]')) return false;
                    if (from.isSame(to, 'day')) {
                      return slotMin >= this.timeToMinutes(lockRule.from_time)
                        && slotMin < this.timeToMinutes(lockRule.to_time);
                    }
                    if (currentDate.isSame(from, 'day')) {
                      return slotMin >= this.timeToMinutes(lockRule.from_time);
                    }
                    if (currentDate.isSame(to, 'day')) {
                      return slotMin < this.timeToMinutes(lockRule.to_time);
                    }
                    return true;
                  });
                  if (manualLock) {
                    sl = true;
                  } else if (availabilities.length) {
                    const dayRules = availabilities.filter(availabilityRule => availabilityRule.days?.[weekday] == 1);
                    if (dayRules.length === 0) {
                      sl = true;
                    } else {
                      const inShift = dayRules.some(rule => rule.shifts?.some(shift => {
                        if (shift.disabled) return false;
                        const fromMinutes = this.timeToMinutes(shift.from);
                        const toMinutes = this.timeToMinutes(shift.to);
                        return slotMin >= fromMinutes && slotMin < toMinutes;
                      }));
                      if (!inShift) {
                        sl = true;
                      } else {
                        sl = !Object.values(allowed).some(timeValue =>
                          slotMin === this.timeToMinutes(timeValue)
                        );
                      }
                    }
                  } else {
                    sl = !Object.values(allowed).some(timeValue =>
                      slotMin === this.timeToMinutes(timeValue)
                    );
                  }
                }
              }
            }
          }
        } catch {
          sl = true;
        }
        slotLocked[currentSlot] = sl;

        // --- isAvailable ---
        let av = true;
        if (!intervalsEmpty) {
          if (settings.available_days?.[weekday] === false) {
            av = false;
          } else {
            const periodAv = holidays.find(holiday => {
              if (!holiday.from_date || !holiday.to_date) return false;
              const from = this.moment(holiday.from_date, 'YYYY-MM-DD');
              const to = this.moment(holiday.to_date, 'YYYY-MM-DD');
              if (!currentDate.isBetween(from, to, 'day', '[]')) return false;
              if (from.isSame(to, 'day')) {
                return slotMin >= this.timeToMinutes(holiday.from_time)
                  && slotMin < this.timeToMinutes(holiday.to_time);
              }
              if (currentDate.isSame(from, 'day')) {
                return slotMin >= this.timeToMinutes(holiday.from_time);
              }
              if (currentDate.isSame(to, 'day')) {
                return slotMin < this.timeToMinutes(holiday.to_time);
              }
              return true;
            });
            if (periodAv) {
              av = false;
            } else {
              const dailyAv = lockedTimeslots.find(lockRule => {
                if (lockRule.assistant_id != null) return false;
                return lockRule.from_date === dateStr
                  && lockRule.to_date === dateStr
                  && slotMin >= this.timeToMinutes(this.normalizeTime(lockRule.from_time))
                  && slotMin < this.timeToMinutes(this.normalizeTime(lockRule.to_time));
              });
              if (dailyAv) {
                av = false;
              } else {
                const manualAv = lockedTimeslots.find(lockRule => {
                  if (dateStr < lockRule.from_date || dateStr > lockRule.to_date) return false;
                  if (dateStr === lockRule.from_date) {
                    return slotMin >= this.timeToMinutes(lockRule.from_time);
                  }
                  if (dateStr === lockRule.to_date) {
                    return slotMin < this.timeToMinutes(lockRule.to_time);
                  }
                  return true;
                });
                if (manualAv) {
                  av = false;
                } else {
                  const fullDay = availabilityStats.find(statItem =>
                    statItem.date === dateStr && statItem.error?.type === 'holiday_rules'
                  );
                  if (fullDay) {
                    av = false;
                  } else if (availabilities.length) {
                    const rule = availabilities.find(availabilityRule => availabilityRule.days?.[weekday]);
                    if (!rule) {
                      av = false;
                    } else {
                      const inShift = rule.shifts?.some(shift => {
                        if (shift.disabled) return false;
                        const fromMinutes = this.timeToMinutes(shift.from);
                        const toMinutes = this.timeToMinutes(shift.to);
                        return slotMin >= fromMinutes && slotMin < toMinutes;
                      });
                      av = inShift && Object.values(allowed).some(timeValue =>
                        slotMin === this.timeToMinutes(timeValue)
                      );
                    }
                  } else {
                    av = Object.values(allowed).some(timeValue =>
                      slotMin === this.timeToMinutes(timeValue)
                    );
                  }
                }
              }
            }
          }
        }
        available[currentSlot] = av;
      }

      return { slotLocked, available, systemLocked, manualLocked };
    },
    async loadTimeslots() {
      const requestKey = 'timeslots';
      const currentShopId = this.shop?.id || null;
      
      // OPTIMIZATION: Use cached timeslots if shop hasn't changed
      if (this.cachedTimeslots && this.cachedTimeslotsShopId === currentShopId) {
        this.timeslots = this.cachedTimeslots;
        this.updateCurrentTimeLinePosition();
        return Promise.resolve({ data: { items: this.cachedTimeslots } });
      }
      
      // Cancel previous timeslots request (Axios 1.x uses AbortController)
      if (this.abortControllers[requestKey]) {
        this.abortControllers[requestKey].abort();
      }
      
      // Create new abort controller
      const controller = new AbortController();
      this.abortControllers[requestKey] = controller;
      
      this.isLoadingTimeslots = true;
      try {
        const response = await this.axios.get('calendar/intervals', {
          params: this.withShop({}),
          signal: controller.signal,
        });
        // "00:00" means midnight at the END of the day (closing time), except
        // when it is the first slot: a 24h salon opens at 00:00.
        const timeslots = (response.data.items || []).map((time, index) =>
          time === '00:00' && index > 0 ? this.END_OF_DAY : time
        );
        
        // Cache timeslots
        this.timeslots = timeslots;
        this.cachedTimeslots = timeslots;
        this.cachedTimeslotsShopId = currentShopId;
        
        this.updateCurrentTimeLinePosition();
        
        // Clear abort controller after success
        delete this.abortControllers[requestKey];
        return response;
      } catch (error) {
        if (error.name === 'AbortError' || error.name === 'CanceledError') {
          console.log('Timeslots request cancelled');
          return;
        }
        throw error;
      } finally {
        this.isLoadingTimeslots = false;
      }
    },
    async loadLockedTimeslots() {
      // This request isn't aborted: ignore the answer if a newer load has started
      const seq = this.loadSeq;
      try {
        // OPTIMIZATION: Load both salon and assistant rules in parallel if in attendant view
        if (this.isAttendantView) {
          const [salonRulesResponse, assistantsResponse] = await Promise.all([
            this.axios.get('holiday-rules', {
              params: this.withShop({
                assistants_mode: false,
                date: this.moment(this.date).format('YYYY-MM-DD'),
              }),
            }),
            this.axios.get('holiday-rules', {
              params: this.withShop({
                assistants_mode: true,
                date: this.moment(this.date).format('YYYY-MM-DD'),
              }),
            })
          ]);

          if (seq !== this.loadSeq) return;

          const salonRules = salonRulesResponse.data?.items || [];
          const assistantsRules = assistantsResponse.data?.assistants_rules || {};
          
          const formattedAssistantRules = Object.entries(assistantsRules).flatMap(([assistantId, rules]) =>
            rules.map(rule => ({
              ...rule,
              assistant_id: Number(assistantId) || null,
              is_manual: rule.is_manual === true,
            }))
          );

          const formattedSalonRules = salonRules.map(r => ({...r, assistant_id: null}));

          this.lockedTimeslots = this.dedupeRules([...formattedSalonRules, ...formattedAssistantRules]);
        } else {
          const salonRulesResponse = await this.axios.get('holiday-rules', {
            params: this.withShop({
              assistants_mode: false,
              date: this.moment(this.date).format('YYYY-MM-DD'),
            }),
          });
          if (seq !== this.loadSeq) return;

          const salonRules = salonRulesResponse.data?.items || [];
          this.lockedTimeslots = this.dedupeRules(salonRules);
        }

        return {data: {status: 'OK'}};
      } catch (error) {
        console.error('Error loading locked timeslots:', error.response?.data || error.message);
        throw error;
      }
    },
    dedupeRules(rules) {
      const seen = new Set();
      return rules.filter(rule => {
        const key = [
          rule.assistant_id ?? null,
          rule.from_date, rule.to_date,
          this.normalizeTime(rule.from_time), this.normalizeTime(rule.to_time),
          rule.daily ? 1 : 0,
          rule.is_manual ? 1 : 0,
        ].join('|');
        if (seen.has(key)) return false;
        seen.add(key);
        return true;
      });
    },
    async loadBookingsList() {
      const requestKey = 'bookings';
      
      // Cancel previous bookings request (Axios 1.x uses AbortController)
      if (this.abortControllers[requestKey]) {
        this.abortControllers[requestKey].abort();
      }
      
      // Create new abort controller
      const controller = new AbortController();
      this.abortControllers[requestKey] = controller;
      
      try {
        this.assistantImagesById = {};
        this.assistantFilterList = [];
        const thumbFetch = this.canUseAssistantFilter ? this.fetchAssistantThumbs() : Promise.resolve();

        const response = await Promise.all([
          this.axios.get('bookings', {
            params: {
              start_date: this.moment(this.date).format('YYYY-MM-DD'),
              end_date: this.moment(this.date).format('YYYY-MM-DD'),
              per_page: -1,
              statuses: [
                'sln-b-pendingpayment', 'sln-b-pending', 'sln-b-paid',
                'sln-b-paylater',
                'sln-b-confirmed',
              ],
              shop: this.shop?.id || null,
            },
            signal: controller.signal,
          }),
          thumbFetch,
        ]).then(([bookingsRes]) => bookingsRes);

        // The thumbnails request isn't aborted, so a replaced request can still get here
        if (controller.signal.aborted) return;

        const newBookings = response.data.items || [];
        this.bookingsList = newBookings;

        if (this.canUseAssistantFilter) {
          await this.enrichAssistantThumbsForBookings(this.bookingsList);
        }

        // Clear abort controller after success, unless a newer request owns it
        if (this.abortControllers[requestKey] === controller) {
          delete this.abortControllers[requestKey];
        }
        return response;
      } catch (error) {
        if (error.name === 'AbortError' || error.name === 'CanceledError') {
          console.log('Bookings request cancelled');
          return;
        }
        console.error('Error loading bookings list:', error);
        throw error;
      }
    },
    updateSlotProcessing({slot, status}) {
      this.slotProcessing = {
        ...this.slotProcessing,
        [slot]: status,
      };
    },
    handleAttendantLock(payload) {
      console.log('Lock payload:', payload);
    },
    handleAttendantUnlock(payload) {
      console.log('Unlock payload:', payload);
    },
    async loadAvailabilityStats(fd, td) {
      this.isLoadingCalendar = true;
      try {
        const response = await this.axios.get('availability/stats', {
          params: this.withShop({
            from_date: this.moment(fd).format('YYYY-MM-DD'),
            to_date: this.moment(td).format('YYYY-MM-DD'),
            staff_mode: 1,
          }),
        });
        this.availabilityStats = response.data.stats;
        return response;
      } finally {
        this.isLoadingCalendar = false;
      }
    },
    async loadAvailabilityIntervals() {
      const requestKey = 'availabilityIntervals';
      
      // Cancel previous availability intervals request (Axios 1.x uses AbortController)
      if (this.abortControllers[requestKey]) {
        this.abortControllers[requestKey].abort();
      }
      
      // Create new abort controller
      const controller = new AbortController();
      this.abortControllers[requestKey] = controller;
      
      const timeParam = this.timeslots.length > 0 ? this.timeslots[0] : '09:00';
      const requestedDate = this.moment(this.date).format('YYYY-MM-DD');
      
      try {
        const response = await this.axios.post('availability/intervals', this.withShop({
          date: requestedDate,
          time: timeParam,
        }), {
          signal: controller.signal,
        });
        
        const intervals = response.data.intervals;
        const returnedDate = intervals?.universalSuggestedDate;
        
        // The reservations calendar is a staff-only view. Staff must always see the
        // requested date's working hours regardless of booking-window restrictions
        // (which only apply to customers). Ignore any date mismatch from the server.
        if (returnedDate && returnedDate !== requestedDate) {
          console.warn(`Date mismatch: requested ${requestedDate}, got ${returnedDate} — using requested date intervals for staff calendar`);
        }
        this.availabilityIntervals = intervals;
        
        // Clear abort controller after success
        delete this.abortControllers[requestKey];
        return response;
      } catch (error) {
        if (error.name === 'AbortError' || error.name === 'CanceledError') {
          console.log('Availability intervals request cancelled');
          return;
        }
        console.error('Error loading availability intervals:', error);
        throw error;
      }
    },
    async loadAttendants() {
      try {
        const response = await this.axios.get('assistants', {
          params: this.withShop({
            per_page: -1,
            orderby: 'order',
            order: 'asc'
          }),
        });
        this.attendants = response.data.items;
        this.attendantsLoaded = true;
        return response;
      } catch (error) {
        console.error("Error loading attendants:", error);
        this.attendantsLoaded = true;
        throw error;
      }
    }
    ,
    async update() {
      // A full load is already fetching the bookings: don't abort its request
      if (this.isLoading) return;
      try {
        await this.loadBookingsList();
        if (this.$refs.attendantTimeSlots) {
          await this.$refs.attendantTimeSlots.updateLockedTimeslots();
        }
      } catch (error) {
        if (error.name !== 'AbortError' && error.name !== 'CanceledError') {
          console.warn('Calendar update failed silently:', error.message);
        }
      }
    },
    withShop(params = {}) {
      if (this.isShopsEnabled && this.selectedShopId) {
        return {...params, shop: this.selectedShopId};
      }
      return {...params};
    },
    addBookingForAttendant({timeslot, attendantId}) {
      const selectedDate = this.modelValue;
      this.$emit("add", selectedDate, timeslot, attendantId);
    },
    handleSearch(value) {
      this.activeSlotIndex = -1;
      if (value) {
        this.loadFilteredBookings(value);
      } else {
        this.loadBookingsList();
      }
    },
    async loadFilteredBookings(searchQuery) {
      this.isLoadingTimeslots = true;
      this.bookingsList = [];
      this.assistantImagesById = {};
      this.assistantFilterList = [];
      const currentView = this.isAttendantView;
      const seq = this.loadSeq;

      try {
        const thumbFetch = this.canUseAssistantFilter ? this.fetchAssistantThumbs() : Promise.resolve();
        const response = await Promise.all([
          this.axios.get('bookings', {
            params: {
              start_date: this.moment(this.date).format('YYYY-MM-DD'),
              end_date: this.moment(this.date).format('YYYY-MM-DD'),
              search: searchQuery,
              per_page: -1,
              statuses: [
                'sln-b-pendingpayment',
                'sln-b-pending',
                'sln-b-paid',
                'sln-b-paylater',
                'sln-b-confirmed',
              ],
              shop: this.shop?.id || null,
            },
          }),
          thumbFetch,
        ]).then(([bookingsRes]) => bookingsRes);

        // The day, shop or view changed while searching
        if (seq !== this.loadSeq) return;

        this.bookingsList = response.data.items;
        if (this.canUseAssistantFilter) {
          await this.enrichAssistantThumbsForBookings(this.bookingsList);
        }
        this.arrangeBookings();
        this.isAttendantView = currentView;
      } finally {
        this.isLoadingTimeslots = false;
      }
    },
    handleSlotLock(rule) {
      this.lockedTimeslots.push(rule);
      this.axios.post('holiday-rules', this.withShop(this.normalizeRule(rule)))
        .catch(() => {
          this.lockedTimeslots = this.lockedTimeslots.filter(r => !this.isSameRule(r, rule));
        });
    },
    async handleSlotUnlock(rule) {
      const slotKey = `${rule.from_time}-${rule.to_time}`;
      this.updateSlotProcessing({slot: slotKey, status: true});
      this.lockedTimeslots = this.lockedTimeslots.filter(r => !this.isSameRule(r, rule));
      this.updateLocalAvailability(rule, true);
      try {
        await this.axios.delete('holiday-rules', {data: this.withShop(this.normalizeRule(rule))});
      } catch (err) {
        this.lockedTimeslots.push(rule);
        console.error('Unlock failed:', err);
      } finally {
        this.updateSlotProcessing({slot: slotKey, status: false});
      }
    },
    updateLocalAvailability(rule, isUnlock) {
      if (!this.availabilityIntervals) return;

      const {times = {}, workTimes = {}} = this.availabilityIntervals;
      const slotDuration = this.calcSlotStep();

      // convert times to minutes
      const startMin = this.timeToMinutes(rule.from_time);
      const endMin = this.timeToMinutes(rule.to_time);

      // if unlock was successful ==> restore slot range into allowed times
      if (isUnlock) {
        const updatedTimes = {...times};
        const updatedWorkTimes = {...workTimes};

        // update the locked timeslots array
        for (let t = startMin; t < endMin; t += slotDuration) {
          const str = `${Math.floor(t / 60)}:${(t % 60).toString().padStart(2, '0')}`;
          updatedTimes[t] = str;
          updatedWorkTimes[t] = str;
        }

        // update local state
        this.availabilityIntervals = {
          ...this.availabilityIntervals,
          times: updatedTimes,
          workTimes: updatedWorkTimes
        };
      }
    },
    isSameRule(ruleA, ruleB) {
      // normalize time format for accurate comparison
      const a_from_time = this.normalizeTime(ruleA.from_time);
      const a_to_time = this.normalizeTime(ruleA.to_time);
      const b_from_time = this.normalizeTime(ruleB.from_time);
      const b_to_time = this.normalizeTime(ruleB.to_time);

      // compare all critical properties: dates, times, assistant ID
      return ruleA.from_date === ruleB.from_date &&
        ruleA.to_date === ruleB.to_date &&
        a_from_time === b_from_time &&
        a_to_time === b_to_time &&
        (ruleA.assistant_id ?? null) === (ruleB.assistant_id ?? null);
    },
    normalizeRule(rule) {
      return {
        from_date: rule.from_date,
        to_date: rule.to_date,
        from_time: this.moment(rule.from_time, 'HH:mm').format('HH:mm'),
        to_time: this.moment(rule.to_time, 'HH:mm').format('HH:mm'),
        daily: true,
        assistant_id: rule.assistant_id ?? null,
      };
    },
    handleMonthYear({year, month}) {
      const fd = new Date(year, month, 1);
      const td = new Date(year, month + 1, 0);
      this.loadAvailabilityStats(fd, td);
    },
    isSlotLocked(currentSlot) {
      const v = this.calendarSlotLookups.slotLocked[currentSlot];
      return v !== undefined ? v : false;
    },
    isAvailable(start) {
      const v = this.calendarSlotLookups.available[start];
      return v !== undefined ? v : true;
    },
    isSystemLocked(currentSlot) {
      const v = this.calendarSlotLookups.systemLocked[currentSlot];
      return v !== undefined ? v : false;
    },
    isManualLocked(start) {
      const v = this.calendarSlotLookups.manualLocked[start];
      return v !== undefined ? v : false;
    },
    normalizeTime(time) {
      if (!time) return time;
      if (time === this.END_OF_DAY || time === '24:00') return this.END_OF_DAY;

      const jsFormat = this.$root.settings?.time_format?.js_format;
      if (jsFormat && jsFormat.toLowerCase() === 'h:iip') {
        // AM/PM display format: input may be a user-visible "1:00pm" or an
        // internally stored 24h time like "13:00" (timeslots, lock rules).
        if (/[ap]m/i.test(time)) {
          return this.moment(time.replace(/\s+/g, '').toUpperCase(), 'h:mmA').format('HH:mm');
        }
        return this.moment(time, 'H:mm').format('HH:mm');
      }

      const momentFormat = this.getTimeFormat();
      return this.moment(time, momentFormat).format('HH:mm');
    },
    timeToMinutes(time) {
      if (!time) return 0;
      if (time === this.END_OF_DAY || time === '24:00') return this.MINUTES_IN_DAY;
      const [hours, minutes] = time.split(':').map(Number);
      return hours * 60 + minutes;
    },
    setSlotProcessing(slotKey, isProcessing) {
      if (isProcessing) {
        this.slotProcessingStates.set(slotKey, true);
      } else {
        this.slotProcessingStates.delete(slotKey);
      }
    },
    toggleSlotActions(idx) {
      if (!this.isDragging && !this.wasRecentlyDragging) {
        this.activeSlotIndex = this.activeSlotIndex === idx ? -1 : idx;
      }
    },
    addBooking(timeslot) {
      const selectedDate = this.modelValue;
      const selectedTime = timeslot || this.timeslots[0];
      this.$emit("add", selectedDate, selectedTime);
    },
    deleteItem(id) {
      this.axios.delete("bookings/" + id).then(() => {
        this.bookingsList = this.bookingsList.filter((item) => item.id !== id);
      });
    },
    handleBookingStatusChanged() {
      this.loadBookingsList();
      const d = this.date;
      const y = d.getFullYear();
      const m = d.getMonth();
      this.loadAvailabilityStats(new Date(y, m, 1), new Date(y, m + 1, 0));
    },
    showDetails(booking) {
      this.$emit("showItem", booking);
    },
    handleResizeStart({ bookingId, originalDuration, originalHeight }) {
      this.resizingBookingId = bookingId;
      
      // Store original state for potential revert
      const booking = this.bookingsList.find(b => b.id === bookingId);
      if (booking) {
        this.originalBookingStates[bookingId] = {
          duration: originalDuration,
          height: originalHeight,
          services: JSON.parse(JSON.stringify(booking.services)), // Deep copy
        };
      }
      
      if (DEBUG) {
        console.log('📍 Resize started, original state saved:', this.originalBookingStates[bookingId]);
      }
    },
    handleResizeUpdate({ bookingId, newDuration, heightPx }) {
      if (DEBUG) {
        console.log('📏 handleResizeUpdate RECEIVED:', { bookingId, newDuration, heightPx });
      }
      
      const booking = this.bookingsList.find(b => b.id === bookingId);
      if (!booking) {
        console.warn('⚠️ Booking not found during resize update:', bookingId);
        return;
      }
      
      // Validate duration during drag (client-side validation)
      const validation = this.validateResizeDuration(booking, newDuration);
      
      if (!validation.valid) {
        // Don't update tempDurations if invalid, but allow visual drag
        // The interaction library will handle constraints
        if (DEBUG) {
          console.warn('⚠️ Invalid duration during drag:', validation.error);
        }
        return;
      }
      
      // Update temporary duration for visual preview
      this.tempDurations[bookingId] = newDuration;
      
      if (DEBUG) {
        console.log('📏 tempDurations updated:', this.tempDurations);
      }
    },
    async handleResizeEnd({ bookingId, finalDuration }) {
      if (DEBUG) {
        console.log('🎯 handleResizeEnd CALLED:', { bookingId, finalDuration });
      }
      
      const duration = finalDuration || this.tempDurations[bookingId];
      
      if (DEBUG) {
        console.log('🎯 Using duration:', duration);
      }
      
      if (!duration) {
        console.error('❌ No duration found! Aborting save.');
        this.revertBookingResize(bookingId);
        return;
      }
      
      const booking = this.bookingsList.find(b => b.id === bookingId);
      if (!booking) {
        console.error('❌ Booking not found! ID:', bookingId);
        this.revertBookingResize(bookingId);
        return;
      }

      // Nothing changed (e.g. a tap on the handle): don't save anything
      const originalState = this.originalBookingStates[bookingId];
      if (originalState && duration === originalState.duration) {
        this.revertBookingResize(bookingId);
        this.resizingBookingId = null;
        return;
      }

      // STEP 1: Validate duration constraints
      const validation = this.validateResizeDuration(booking, duration);
      if (!validation.valid) {
        this.showResizeError(validation.error);
        this.revertBookingResize(bookingId);
        this.resizingBookingId = null;
        return;
      }
      
      // Overlaps with other bookings are not blocked here: the server reports
      // them when saving and the user may keep the new duration anyway.

      // STEP 3: Work out each service's new length. Earlier services keep their
      // current span; only the last one absorbs the change, so a multi-service
      // booking ends at the new end time instead of multiplying the duration.
      const toDurationStr = (minutes) =>
        `${String(Math.floor(minutes / 60)).padStart(2, '0')}:${String(minutes % 60).padStart(2, '0')}`;
      const newEnd = this.getMinutes(booking.time) + duration;
      const lastIndex = booking.services.length - 1;
      const serviceDurations = booking.services.map((s, index) => {
        if (index === lastIndex) {
          return newEnd - this.getMinutes(s.start_at || booking.time);
        }
        return s.start_at && s.end_at ? this.getMinutes(s.end_at) - this.getMinutes(s.start_at) : 0;
      });

      if (serviceDurations.some(minutes => !(minutes > 0))) {
        this.showResizeError('Duration too short for the services in this booking');
        this.revertBookingResize(bookingId);
        this.resizingBookingId = null;
        return;
      }

      // STEP 4: Ask the user to confirm the new duration before saving (in-app popup)
      const formatMinutes = (minutes) => {
        const h = Math.floor(minutes / 60);
        const m = minutes % 60;
        if (h > 0 && m > 0) return `${h}h ${m}min`;
        return h > 0 ? `${h}h` : `${m}min`;
      };
      const confirmArgs = [
        formatMinutes(originalState ? originalState.duration : this.getBookingEnd(booking) - this.getBookingStart(booking)),
        formatMinutes(duration),
        this.timeFormat(booking.time),
        this.timeFormat(toDurationStr(newEnd % this.MINUTES_IN_DAY)),
      ];
      const confirmText = (this.getLabel('resizeBookingConfirmText') || 'This booking will change from %s to %s (%s – %s).')
        .replace(/%s/g, (match) => confirmArgs.length ? confirmArgs.shift() : match);
      if (!(await this.askResizeConfirm(confirmText))) {
        this.revertBookingResize(bookingId);
        this.resizingBookingId = null;
        return;
      }

      // STEP 5: Set loading state and save
      this.savingBookingIds.add(bookingId);
      this.tempDurations[bookingId] = duration; // Keep visual state during save

      try {
        const durationStr = toDurationStr(duration);

        const payload = {
          date: booking.date,
          time: booking.time,
          services: booking.services.map((s, index) => ({
            service_id: s.service_id,
            assistant_id: s.assistant_id || 0,
            resource_id: s.resource_id || 0,
            duration: toDurationStr(serviceDurations[index])
          }))
        };
        
        if (DEBUG) {
          console.log('📤 SENDING PUT request:', payload);
        }
        
        const response = await this.saveBookingAllowingConflicts(
          (extra) => this.axios.put(`bookings/${bookingId}`, {...payload, ...extra})
        );
        if (!response) {
          // Conflict warning cancelled: keep the old duration
          this.revertBookingResize(bookingId);
          return;
        }

        console.log('📥 PUT response:', response.data);
        console.log(`✅ Duration saved: ${durationStr} (${duration} min)`);
        
        // Update booking locally to maintain visual state
        const updatedBooking = this.bookingsList.find(b => b.id === bookingId);
        if (updatedBooking && updatedBooking.services && updatedBooking.services.length > 0) {
          updatedBooking.services.forEach((service, index) => {
            service.duration = toDurationStr(serviceDurations[index]);
          });
        }
        
        // Load fresh data from server
        await this.loadBookingsList();
        
        // Wait for Vue to update the DOM before cleaning up
        await this.$nextTick();
        
        // Clear inline height style that was set during resize (let Vue handle styling)
        const bookingCardRefs = this.$refs.bookingCard;
        if (bookingCardRefs) {
          const cards = Array.isArray(bookingCardRefs) ? bookingCardRefs : [bookingCardRefs];
          for (const card of cards) {
            if (card && (card.booking?.id === bookingId || card.$attrs?.booking?.id === bookingId)) {
              const bookingWrapper = card.$el?.querySelector?.('.booking-wrapper') || card.$el;
              if (bookingWrapper) {
                bookingWrapper.style.height = '';
                console.log('🧹 Cleared inline height style for booking', bookingId);
              }
              break;
            }
          }
        }
        
        // Verify the booking was updated correctly before cleaning up
        const reloadedBooking = this.bookingsList.find(b => b.id === bookingId);
        if (reloadedBooking) {
          // Get duration using the same logic as BookingCard.getBookingDuration()
          const service = reloadedBooking.services && reloadedBooking.services[0];
          let reloadedDuration = 30; // default
          
          if (service) {
            // Try service.duration first
            if (service.duration) {
              const [hours, mins] = service.duration.split(':').map(Number);
              reloadedDuration = hours * 60 + mins;
            }
            // Calculate from start_at and end_at (backend response format)
            else if (service.start_at && service.end_at) {
              const [startH, startM] = service.start_at.split(':').map(Number);
              const [endH, endM] = service.end_at.split(':').map(Number);
              const startMinutes = startH * 60 + startM;
              const endMinutes = endH * 60 + endM;
              reloadedDuration = endMinutes - startMinutes;
            }
          }
          
          // Fallback to booking.duration if available
          if (reloadedDuration === 30 && reloadedBooking.duration) {
            const [hours, mins] = reloadedBooking.duration.split(':').map(Number);
            reloadedDuration = hours * 60 + mins;
          }
          
          console.log('🔍 Duration verification:', {
            expected: duration,
            reloaded: reloadedDuration,
            service: service ? { start_at: service.start_at, end_at: service.end_at, duration: service.duration } : null,
            bookingDuration: reloadedBooking.duration
          });
          
          if (Math.abs(reloadedDuration - duration) <= 1) { // Allow 1 minute tolerance
            // Booking was updated correctly, clean up temp state
            delete this.tempDurations[bookingId];
            delete this.originalBookingStates[bookingId];
            console.log('✅ Resize completed successfully, booking updated correctly');
          } else {
            // Duration mismatch, keep temp state to maintain visual
            console.warn('⚠️ Duration mismatch after reload. Expected:', duration, 'Got:', reloadedDuration);
            // Keep tempDurations to maintain visual state
          }
        } else {
          console.error('❌ Booking not found after reload!');
        }
        
      } catch (error) {
        console.error('❌ Failed to save duration:', error);
        
        // Show error message
        const errorMessage = error.response?.data?.message || 'Failed to update booking. Please try again.';
        this.showResizeError(errorMessage);
        
        // Revert visual state on error
        this.revertBookingResize(bookingId);
        
      } finally {
        this.savingBookingIds.delete(bookingId);
        this.resizingBookingId = null;
      }
    },
    updateCurrentTimeLinePosition() {
      if (!this.timeslots || !this.timeslots.length) {
        this.showCurrentTimeLine = false;
        return;
      }
      const startTime = this.timeslots[0];
      const endTime = this.timeslots[this.timeslots.length - 1];
      const now = this.moment();

      const opening = this.moment(startTime, 'HH:mm')
        .year(now.year())
        .month(now.month())
        .date(now.date());
      let closing = this.moment(endTime, 'HH:mm')
        .year(now.year())
        .month(now.month())
        .date(now.date());
      if (closing.isBefore(opening)) {
        closing = closing.add(1, 'day');
      }

      if (now.isBefore(opening)) {
        this.currentTimeLinePosition = 0;
        this.showCurrentTimeLine = true;
        return;
      }

      if (now.isAfter(closing)) {
        this.currentTimeLinePosition = this.timeslots.length * this.slotHeight - 2;
        this.showCurrentTimeLine = true;
        return;
      }

      const slotDuration = this.calcSlotStep();
      const minutesSinceOpening = now.diff(opening, 'minute');
      const position = (minutesSinceOpening / slotDuration) * this.slotHeight;

      this.currentTimeLinePosition = Math.max(
        0,
        Math.min(position, this.timeslots.length * this.slotHeight)
      );
      this.showCurrentTimeLine = true;
    },
    arrangeBookings() {
      if (!Array.isArray(this.bookingsList)) return;

      this.columns = [];
      const sorted = [...this.bookingsList].sort((a, b) => {
        const aStart = this.getBookingStart(a);
        const bStart = this.getBookingStart(b);
        return aStart - bStart;
      });

      sorted.forEach((booking) => {
        if (booking) {
          booking._column = this.findFreeColumn(booking);
        }
      });
      
      // OPTIMIZATION: Defer DOM manipulation to next tick to avoid blocking
      this.$nextTick(() => {
        const currentTimeLine = document.querySelector('.current-time-line');
        if (!currentTimeLine) return;
        
        const isToday = this.moment(this.date).isSame(this.moment(), 'day');
        
        if (isToday) {
          currentTimeLine.style.display = 'block';
          // OPTIMIZATION: Use requestAnimationFrame for smooth scrolling without blocking
          requestAnimationFrame(() => {
            currentTimeLine.scrollIntoView({
              behavior: 'smooth',
              block: 'center'
            });
          });
        } else {
          currentTimeLine.style.display = 'none';
        }
      });
    },
    findFreeColumn(booking) {

      for (let column = 0; column < this.columns.length; column++) {
        if (!this.doesOverlapColumn(booking, this.columns[column])) {
          this.columns[column].push(booking);
          return column;
        }
      }

      this.columns.push([booking]);
      return this.columns.length - 1;
    },
    doesOverlapColumn(newBooking, columnBookings) {
      const newStart = this.getBookingStart(newBooking);
      const newEnd = this.getBookingEnd(newBooking);

      return columnBookings.some(existingBooking => {
        const existingStart = this.getBookingStart(existingBooking);
        const existingEnd = this.getBookingEnd(existingBooking);
        return (newStart < existingEnd && newEnd > existingStart);
      });
    },
    hasOverlappingBookings(slotIndex) {
      const slotStart = this.getMinutes(this.timeslots[slotIndex]);
      const slotEnd = (slotIndex + 1 < this.timeslots.length)
        ? this.getMinutes(this.timeslots[slotIndex + 1])
        : slotStart + this.calcSlotStep();

      return this.bookingsList.some((booking) => {
        const bookingStart = this.getBookingStart(booking);
        const bookingEnd = this.getBookingEnd(booking);
        return bookingStart < slotEnd && bookingEnd > slotStart;
      });
    },
    calcSlotStep() {
      if (!this.timeslots || this.timeslots.length < 2) return 30;
      const t1 = this.getMinutes(this.timeslots[0]);
      const t2 = this.getMinutes(this.timeslots[1]);
      return t2 - t1;
    },
    getBookingStart(booking) {
      if (!booking || !booking.time) return 0;
      return this.getMinutes(booking.time);
    },
    getBookingEnd(booking) {
      if (!booking) return 0;

      let realEndTime = booking.time;
      if (booking.services?.length) {
        const lastService = booking.services[booking.services.length - 1];
        realEndTime = lastService.end_at || booking.time;
      }

      const startMin = this.getMinutes(booking.time);
      const endMin = this.getMinutes(realEndTime);
      const realDuration = endMin - startMin;

      const duration = this.getDisplayDuration(booking, realDuration);

      return startMin + duration;
    },
    getBookingStyle(booking) {
      const openStr = this.timeslots[0];
      const openMin = this.getMinutes(openStr);
      let startMin, endMin, duration;

      if (this.isAttendantView) {
        startMin = this.getMinutes(booking._serviceTime.start);
        const realDuration = this.getMinutes(booking._serviceTime.end) - startMin;
        duration = this.getDisplayDuration(booking, realDuration);
        endMin = startMin + duration;
      } else {
        startMin = this.getMinutes(booking.time);
        if (booking.services?.length) {
          const latestEndMin = Math.max(
            ...booking.services.map(s => this.getMinutes(s.end_at || booking.time))
          );
          const realDuration = latestEndMin - startMin;
          duration = this.getDisplayDuration(booking, realDuration);
          endMin = startMin + duration;
        } else {
          duration = this.getDefaultDuration(booking);
          endMin = startMin + duration;
        }
      }
      
      // OVERRIDE duration if booking is being resized
      if (this.tempDurations[booking.id]) {
        duration = this.tempDurations[booking.id];
        endMin = startMin + duration;
      }

      const pxPerMin = this.slotHeight / this.calcSlotStep();
      const topPx = (startMin - openMin) * pxPerMin;
      const heightPx = Math.max((endMin - startMin) * pxPerMin, this.slotHeight);

      let leftPx = 0;
      if (this.isAttendantView) {
        const columnIndex = this.sortedAttendants.findIndex(a => a.id === booking._assistantId);
        if (columnIndex >= 0) {
          leftPx = this.getAssistantColumnLeft(columnIndex);
          leftPx += this.getBookingPosition(booking);
        }
      } else {
        const colIndex = booking._column || 0;
        leftPx = colIndex * this.cardWidth;
      }

      return {
        position: "absolute",
        top: `${topPx}px`,
        left: `${leftPx}px`,
        width: `${this.cardWidth}px`,
        height: `${heightPx}px`,
      };
    },
    getTimeSlotLineStyle(index) {
      const topPx = index * this.slotHeight;
      return {
        position: "absolute",
        left: "0",
        right: "0",
        top: `${topPx}px`,
        height: `${this.slotHeight}px`,
        display: "flex",
        alignItems: "center",
        borderTop: index > 0 ? "1px solid #E2E8F0" : "none",
        backgroundColor: "#F4F6FA",
        boxSizing: "border-box",
      };
    },
    getAssistantColumnLeft(index) {
      return this.sortedAttendants.slice(0, index).reduce((sum, attendant) => {
        const width = this.columnWidths[attendant.id] || this.attendantColumnWidth;
        return sum + width + this.attendantColumnGap;
      }, 0);
    },
    getBookingPosition(booking) {
      const attendantId = booking._assistantId;

      const startMin = this.getMinutes(booking._serviceTime.start);
      const realDuration = this.getMinutes(booking._serviceTime.end) - startMin;
      const displayDuration = this.getDisplayDuration(booking, realDuration);
      const bookingEnd = startMin + displayDuration;

      const overlappingBookings = this.processedBookings
        .filter(b => {
          if (b._assistantId !== attendantId || b.id === booking.id) return false;
          const bStart = this.getMinutes(b._serviceTime.start);
          const bRealDuration = this.getMinutes(b._serviceTime.end) - bStart;
          const bDisplayDuration = this.getDisplayDuration(b, bRealDuration);
          const bEnd = bStart + bDisplayDuration;
          return startMin < bEnd && bookingEnd > bStart;
        })
        .sort((a, b) => {
          const timeA = this.getMinutes(a._serviceTime.start);
          const timeB = this.getMinutes(b._serviceTime.start);
          return timeA === timeB ? a.id - b.id : timeA - timeB;
        });

      if (overlappingBookings.length === 0) {
        booking._position = 0;
        return 0;
      }

      const usedPositions = new Set(overlappingBookings.map(b => b._position || 0));

      let position = 0;
      while (usedPositions.has(position)) {
        position++;
      }
      booking._position = position;

      return position * this.cardWidth;
    },
    getMinutes(str) {
      if (str === this.END_OF_DAY || str === '24:00') return this.MINUTES_IN_DAY;
      const [hh, mm] = str.split(":").map(Number);
      return hh * 60 + mm;
    },
    getDefaultDuration(booking) {
      if (!booking.services?.length) return 30;
      return this.getDisplayDuration(booking, 30);
    },
    getDisplayDuration(booking, realDuration) {
      /* if (booking.services?.length === 1 && realDuration === 15) {
         return 30;
       }*/
      /*if (realDuration <= 30) return 30;
      if (realDuration <= 45) return 45;*/
      //return Math.ceil(realDuration / 30) * 30;
      return realDuration;
    },
    calculateEndTime(startTime, durationMinutes) {
      const [hours, minutes] = startTime.split(":").map(Number);
      const totalMinutes = hours * 60 + minutes + durationMinutes;
      const newHours = Math.floor(totalMinutes / 60);
      const newMinutes = totalMinutes % 60;
      return `${String(newHours).padStart(2, "0")}:${String(newMinutes).padStart(2, "0")}`;
    },
    onMouseDown(e) {
      if (!this.$refs.dragScrollContainer) return;
      this.possibleDrag = true;
      this.isDragging = false;
      this.wasRecentlyDragging = false;
      this.startX = e.pageX - this.$refs.dragScrollContainer.offsetLeft;
      this.scrollLeft = this.$refs.dragScrollContainer.scrollLeft;
      document.body.style.userSelect = "none";
    },
    onMouseMove(e) {
      if (!this.possibleDrag) return;
      const x = e.pageX - this.$refs.dragScrollContainer.offsetLeft;
      const walk = Math.abs(x - this.startX);
      if (walk > 5) {
        this.isDragging = true;
        this.activeSlotIndex = -1;
      }
      if (this.isDragging) {
        e.preventDefault();
        this.$refs.dragScrollContainer.scrollLeft =
          this.scrollLeft - (x - this.startX);
      }
    },
    onMouseUp() {
      this.possibleDrag = false;
      if (this.isDragging) {
        this.isDragging = false;
        this.wasRecentlyDragging = true;
        setTimeout(() => {
          this.wasRecentlyDragging = false;
        }, 200);
      }
      document.body.style.userSelect = "";
    },
    onMouseLeave() {
      if (this.possibleDrag) {
        this.onMouseUp();
      }
    },
    onTouchStart(e) {
      if (!this.$refs.dragScrollContainer) return;
      this.isDragging = false;
      this.possibleDrag = true;
      this.startX = e.touches[0].clientX - this.$refs.dragScrollContainer.offsetLeft;
      this.startY = e.touches[0].clientY;
      this.scrollLeft = this.$refs.dragScrollContainer.scrollLeft;
    },
    onTouchMove(e) {
      if (!this.possibleDrag) return;
      const x = e.touches[0].clientX - this.$refs.dragScrollContainer.offsetLeft;
      const y = e.touches[0].clientY;
      const walkX = Math.abs(x - this.startX);
      const walkY = Math.abs(y - this.startY);
      if (walkX > 5 && walkX > walkY) {
        this.isDragging = true;
        this.activeSlotIndex = -1;
        if (e.cancelable) e.preventDefault();
        this.$refs.dragScrollContainer.scrollLeft =
          this.scrollLeft - (x - this.startX);
      }
    },
    onTouchEnd() {
      this.possibleDrag = false;
      if (this.isDragging) {
        this.isDragging = false;
        this.wasRecentlyDragging = true;
        setTimeout(() => {
          this.wasRecentlyDragging = false;
        }, 200);
      }
    },
    handleOutsideClick() {
      if (!this.isDragging && !this.wasRecentlyDragging) {
        this.activeSlotIndex = -1;
      }
    },
    viewCustomerProfile(customer) {
      this.$emit("viewCustomerProfile", customer);
    },
    
    // RESIZE VALIDATION AND HELPER METHODS
    
    getDayBounds() {
      // Calculate the available time range for the current day
      if (!this.timeslots || this.timeslots.length === 0) {
        return { minTime: 0, maxTime: this.MINUTES_IN_DAY };
      }
      
      const firstSlot = this.timeslots[0];
      const lastSlot = this.timeslots[this.timeslots.length - 1];
      
      return {
        minTime: this.getMinutes(firstSlot),
        maxTime: this.getMinutes(lastSlot === this.END_OF_DAY ? '23:59' : lastSlot),
      };
    },
    
    validateResizeDuration(booking, newDuration) {
      // Get minimum duration from settings (interval)
      const intervalSetting = this.$root.settings?.interval;
      let minDuration = 10; // default fallback
      
      if (typeof intervalSetting === 'number') {
        minDuration = intervalSetting;
      } else if (typeof intervalSetting === 'string') {
        const [hours, mins] = intervalSetting.split(':').map(Number);
        minDuration = hours * 60 + mins;
      }
      
      // Check minimum duration
      if (newDuration < minDuration) {
        return {
          valid: false,
          error: `Duration too short (minimum: ${minDuration} minutes)`,
        };
      }
      
      // Check maximum bounds (day boundaries)
      const bookingStart = this.getMinutes(booking.time);
      const newEndTime = bookingStart + newDuration;
      const dayBounds = this.getDayBounds();
      
      if (newEndTime > dayBounds.maxTime) {
        return {
          valid: false,
          error: 'Cannot extend beyond opening hours',
        };
      }
      
      return { valid: true };
    },
    
    askResizeConfirm(message) {
      // A previous prompt still open counts as cancelled
      this.resolveResizeConfirm(false);
      return new Promise((resolve) => {
        this.resizeConfirm = { visible: true, message, resolve };
      });
    },
    resolveResizeConfirm(answer) {
      const { resolve } = this.resizeConfirm;
      this.resizeConfirm = { visible: false, message: '', resolve: null };
      if (resolve) {
        resolve(answer);
      }
    },
    revertBookingResize(bookingId) {
      // Restore original state
      const originalState = this.originalBookingStates[bookingId];
      if (!originalState) {
        console.warn('⚠️ No original state found for booking:', bookingId);
        return;
      }
      
      // Remove temporary duration to restore original visual state
      delete this.tempDurations[bookingId];
      
      // Call revert method on BookingCard component if accessible
      const bookingCardRefs = this.$refs.bookingCard;
      if (bookingCardRefs) {
        // Note: Since we're using v-for, refs might be an array
        const cards = Array.isArray(bookingCardRefs) ? bookingCardRefs : [bookingCardRefs];
        const card = cards.find(c => c && c.booking && c.booking.id === bookingId);
        if (card && typeof card.revertResize === 'function') {
          card.revertResize();
        }
      }
      
      // Force Vue to update the UI
      if (DEBUG) {
        console.log('🔄 Reverted booking resize:', bookingId);
      }
      
      // Clean up stored state
      delete this.originalBookingStates[bookingId];
    },
    
    showResizeError(message) {
      // Use Bootstrap Vue 3 toast notification
      this.$bvToast?.toast(message, {
        title: 'Resize Error',
        variant: 'danger',
        solid: true,
        autoHideDelay: 5000,
        toaster: 'b-toaster-top-center',
      });
      
      // Fallback to console if toast is not available
      if (!this.$bvToast) {
        console.error('Resize error:', message);
        alert(message); // Simple fallback
      }
    },
    
    getMaxDurationForBooking(booking) {
      // Calculate maximum duration based on day boundaries
      const bookingStart = this.getMinutes(booking.time);
      const dayBounds = this.getDayBounds();
      const maxDuration = dayBounds.maxTime - bookingStart;
      
      return Math.max(maxDuration, this.calcSlotStep()); // At least one slot
    }
  },
  emits: [
    "update:modelValue",
    'update:lockedTimeslots',
    "add",
    "showItem",
    "viewCustomerProfile",
    "lock",
    "unlock",
    "lock-start",
    "lock-end",
    "unlock-start",
  ],
};
</script>

<style scoped>
.reservations-calendar {
  margin-bottom: 48px;
}

.calendar-header {
  margin-bottom: 16px;
}

.screen-title {
  text-align: left;
  font-weight: 700;
  color: #0F172A;
  font-size: 22px;
  margin: 0;
  line-height: 1.2;
}

.screen-subtitle {
  font-size: 16px;
  font-weight: 500;
  color: var(--color-text-secondary, #64748B);
}

.screen-subtitle--warning {
  color: var(--color-warning, #F59E0B);
  font-style: italic;
}

.slots {
  margin-top: 12px;
  background: #F4F6FA;
  padding: 16px;
  border-radius: 12px;
  position: relative;
}

.slots.slots--assistants .current-time-line {
  margin-top: 64px;
}

.slots.slots--assistants .slots-content,
.slots.slots--assistants .time-axis {
  padding-top: 64px;
}

.slots-inner {
  position: relative;
  display: flex;
}

.slots-content {
  display: flex;
  position: relative;
  flex: 1;
  overflow-x: auto;
  overflow-y: hidden;
  scrollbar-width: none;
  -webkit-overflow-scrolling: touch;
  transition: .15s ease-in-out;
}

.slots-content * {
  cursor: default;
}

.slots-content::-webkit-scrollbar {
  display: none;
}

.slots-content, .slots-content * {
  user-select: none;
}

.bookings-canvas {
  position: relative;
  min-width: calc(100% + 245px);
  width: auto;
  height: auto;
  overflow: visible;
}

.booking-card {
  z-index: 11;
  display: flex;
  padding: 10px;
  pointer-events: none;
}

.current-time-line {
  position: absolute;
  left: 0;
  right: 0;
  height: 2px;
  background-color: #2563EB;
  z-index: 555;
  pointer-events: none;
}

.current-time-line::before, .current-time-line::after {
  content: '';
  position: absolute;
  background-color: #2563EB;
  top: 50%;
  width: 16px;
  height: 16px;
  mask-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 320 512'%3E%3Cpath d='M310.6 233.4a32 32 0 0 1 0 45.3l-192 192a32 32 0 0 1-45.3-45.3L242.7 256 73.4 86.6a32 32 0 0 1 45.3-45.3l192 192z'/%3E%3C/svg%3E");
  mask-repeat: no-repeat;
  mask-size: contain;
  mask-position: center;
}

.current-time-line::before {
  transform: translateY(-50%);
  left: -13px;
}

.current-time-line::after {
  transform: translateY(-50%) rotate(180deg);
  right: -13px;
}

.spinner-wrapper {
  width: 100%;
  height: 100%;
  position: absolute;
  background-color: #e0e0e0d1;
  opacity: 0.5;
  inset: 0;
  border-radius: 12px;
}

/* Skeleton Loader */
.skeleton-loader {
  display: flex;
  gap: 12px;
  width: 100%;
  min-height: 600px;
  overflow: hidden;
}

.skeleton-column {
  flex: 1;
  background: linear-gradient(90deg, #E2E8F0 25%, #CBD5E1 50%, #E2E8F0 75%);
  background-size: 200% 100%;
  animation: skeleton-shimmer 1.5s infinite;
  border-radius: 8px;
  min-width: 60px;
}

@keyframes skeleton-shimmer {
  0% {
    background-position: 200% 0;
  }
  100% {
    background-position: -200% 0;
  }
}

.attendant-column {
  position: relative;
  width: 100%;
  display: flex;
  flex-direction: column;
}

.time-slot-actions {
  position: absolute;
  display: flex;
  align-items: center;
  gap: 16px;
  z-index: 20;
  left: 50%;
  transform: translateX(-50%);
}

.toast-container-custom {
  z-index: 9999;
}

</style>
