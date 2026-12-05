<?php


final class SLN_Wrapper_Booking_Service
{
    private $data;

    /**
     * SLN_Wrapper_Booking_Service constructor.
     *
     * @param $data
     */
    public function __construct($data)
    {
        // SMART AVAILABILITY: Check for false marker (auto-assignment deferred)
        $hasAttendant = isset($data['attendant']) && $data['attendant'] !== false && !empty($data['attendant']);
        $data['break_duration'] = isset($data['break_duration']) ? $data['break_duration'] : '00:00';
        $this->data = array();

        if(!empty($data['service'])) $this->data['service'] = SLN_Plugin::getInstance()->createService($data['service']);

        $this->data['attendant'] = $hasAttendant ?
                apply_filters('sln.booking_services.buildAttendant', SLN_Plugin::getInstance()->createAttendant($data['attendant']))
                :
                false;

        if(!empty($data['start_date']) && !empty($data['start_time'])) $this->data['starts_at'] = new SLN_DateTime(
                SLN_Func::filter($data['start_date'], 'date').' '.SLN_Func::filter($data['start_time'], 'time'),SLN_TimeFunc::getWpTimezone()
        );
        if(!empty($data['duration']))
            $this->data['duration'] = new SLN_DateTime('1970-01-01 '.SLN_Func::filter($data['duration'], 'time'));

        if(!empty($data['break_duration']))
            $this->data['break_duration'] = new SLN_DateTime('1970-01-01 '.SLN_Func::filter($data['break_duration'], 'time'));

        if(!empty($data['duration']) && !empty($data['break_duration']))
            $this->data['total_duration'] = new SLN_DateTime('1970-01-01 '.SLN_Func::convertToHoursMins(SLN_Func::getMinutesFromDuration($data['duration']) + SLN_Func::getMinutesFromDuration($data['break_duration'])));

	$this->data['price'] = null;

	// Keep a stored 0 (package credits): only a missing price stays null, see hasPrice().
	if(isset($data['price']) && $data['price'] !== '') $this->data['price'] = $data['price'];
        if(!empty($data['exec_order'])) $this->data['exec_order'] = $data['exec_order'];

        $this->data['service'] = apply_filters('sln.booking_services.buildService', $this->data['service']);

        $lineBreakMins = SLN_Func::getMinutesFromDuration($data['break_duration']);
        $hasService    = $this->data['service'] instanceof SLN_Wrapper_ServiceInterface;
        $svcBdd        = $hasService ? $this->data['service']->getBreakDurationData() : null;
        $bdd           = (isset($data['break_duration_data']) && is_array($data['break_duration_data']))
            ? $data['break_duration_data']
            : null;

        if ($bdd !== null && isset($bdd['from'], $bdd['to']) && intval($bdd['to']) > intval($bdd['from'])) {
            $bf = intval($bdd['from']);
            $bt = intval($bdd['to']);
            // Legacy / admin-save rows often omitted break_duration_data; fallback used from=0 and
            // to=break length only, so the pause looked like it started at service start. If the
            // service template defines a later window with the same break length, prefer it.
            if (
                $lineBreakMins > 0
                && $hasService && $svcBdd && isset($svcBdd['from'], $svcBdd['to'])
                && intval($svcBdd['from']) > 0
                && intval($svcBdd['to']) > intval($svcBdd['from'])
                && $bf === 0
                && ($bt - $bf) === $lineBreakMins
                && (intval($svcBdd['to']) - intval($svcBdd['from'])) === $lineBreakMins
            ) {
                $this->data['break_duration_data'] = $svcBdd;
            } else {
                $this->data['break_duration_data'] = array('from' => $bf, 'to' => $bt);
            }
        } elseif ($hasService && $svcBdd) {
            $this->data['break_duration_data'] = $svcBdd;
        } else {
            $this->data['break_duration_data'] = array(
                'from' => 0,
                'to'   => $lineBreakMins,
            );
        }

		if (!empty($data['parallel_exec'])) {
			$this->data['parallel_exec'] = $data['parallel_exec'];
		}
		if (!empty($data['parallel_partner_scoped'])) {
			$this->data['parallel_partner_scoped'] = true;
		}

        if (isset($data['count'])) {
            $c = (int) $data['count'];
            // Never persist 0 / negative counts (breaks variable-duration: price * count becomes negative; tips look like "tip - service").
            $this->data['count'] = $c > 0 ? $c : 1;
        }
        if (!empty($data['resource'])) {
            $this->data['resource'] = SLN_Plugin::getInstance()->createResource($data['resource']);
        }
    }

    /**
     * @param SLN_Wrapper_AttendantInterface|false $attendant
     */
    public function setAttendant($attendant = false) {
        $this->data['attendant'] = $attendant;
    }

    /**
     * @return SLN_DateTime
     */
    public function getDuration()
    {
        return $this->data['duration'];
    }

    /**
     * @return SLN_DateTime
     */
    public function getBreakDuration()
    {
        return $this->data['break_duration'];
    }

    /**
     * @return array
     */
    public function getBreakDurationData()
    {
        return $this->data['break_duration_data'];
    }

    /**
     * @return SLN_DateTime
     */
    public function getTotalDuration()
    {
        return $this->data['total_duration'];
    }

    /**
     * @return float
     */
    public function getPrice()
    {
        return floatval($this->data['price']);
    }

    /**
     * False for older bookings that did not store a price. A stored 0 (a service
     * covered by package credits, a free service) is a price.
     *
     * @return bool
     */
    public function hasPrice()
    {
        return isset($this->data['price']) && $this->data['price'] !== '';
    }

    public function setPrice($price)
    {
        $this->data['price'] = $price;
    }

    /**
     * @return SLN_Wrapper_ServiceInterface
     */
    public function getService()
    {
        return $this->data['service'];
    }

    /**
     * @return SLN_Wrapper_AttendantInterface|false
     */
    public function getAttendant()
    {
        return $this->data['attendant'];
    }

    /**
     * @return SLN_Wrapper_ResourceInterface|false
     */
    public function getResource()
    {
        return isset($this->data['resource']) && !empty($this->data['resource']) ? $this->data['resource'] : null;
    }

    /**
     * @return SLN_DateTime
     */
    public function getStartsAt()
    {
        return $this->data['starts_at'];
    }

    public function getStartsAtForDayBooking($day){
        $s = $this->getService();
        $lockMinutes = ($s instanceof SLN_Wrapper_ServiceInterface) ? $s->getLockInterval() : 0;
        $ret = clone $this->data['starts_at'];
        $ret->modify('-' . $lockMinutes . ' minutes');
        if ($ret < $day) {
            $ret = new SLN_DateTime($day->format('Y-m-d'));
            return $ret;
        }
        return $ret;
    }

    /**
     * @return SLN_DateTime
     */
    public function getEndsAt()
    {
        $minutes = SLN_Func::getMinutesFromDuration($this->getTotalDuration()) * $this->getCountServices();
        $endsAt = clone $this->getStartsAt();
        $endsAt->modify('+'.$minutes.' minutes');

        return $endsAt;
    }

    public function getEndsAtForDayBooking($day){
        $s = $this->getService();
        $extraMinutes = 0;
        if ($s instanceof SLN_Wrapper_ServiceInterface) {
            $extraMinutes = $s->getOffsetInterval() + $s->getLockInterval();
        }
        return $this->getEndsAt()->modify('+' . $extraMinutes . ' minutes');
    }

	public function getParallelExec() {
		return !empty($this->data['parallel_exec']) ? $this->data['parallel_exec'] : false;
	}

	/**
	 * True when this line shares the booking start only because a partner list matched.
	 * Legacy "parallel with every service" lines stay false.
	 *
	 * @return bool
	 */
	public function isParallelPartnerScoped() {
		return !empty($this->data['parallel_partner_scoped']);
	}

    public function getCountServices() {
        if (! isset($this->data['count'])) {
            return 1;
        }
        $c = (int) $this->data['count'];

        // Corrupt or placeholder values (e.g. -1 from bad request/meta) must not flip line totals negative
        // when variable-duration pricing multiplies price * count (tips then look like "tip - service").
        return $c > 0 ? $c : 1;
    }

    private function processBreakInfo() {
        if (isset($this->breakProcessed)) {
            return;
        }
        $minutes      = SLN_Func::getMinutesFromDuration($this->getDuration());
        $breakMinutes = SLN_Func::getMinutesFromDuration($this->getBreakDuration());

        if ($breakMinutes) {
            $busyTime = $minutes;
            $busyPart = (int) ceil($busyTime / 2);

            $breakMinutesData = $this->getBreakDurationData();

            $breakStartsAt = clone $this->getStartsAt();
            $breakStartsAt->modify('+'.$breakMinutesData['from'].' minutes');

            $breakEndsAt = clone $this->getStartsAt();
            $breakEndsAt->modify('+'.$breakMinutesData['to'].' minutes');

            $bookingOffsetEnabled = SLN_Plugin::getInstance()->getSettings()->get('reservation_interval_enabled');
            if ($bookingOffsetEnabled) {
                $bookingOffset = SLN_Plugin::getInstance()->getSettings()->get('minutes_between_reservation');
            } else {
                $bookingOffset = 0;
            }

            $breakWithOffsetStartsAt = clone $breakStartsAt;
            $breakWithOffsetStartsAt->modify('+'.$bookingOffset.' minutes');

            $breakWithOffsetEndsAt = clone $breakEndsAt;
            $breakWithOffsetEndsAt->modify('-'.$bookingOffset.' minutes');
        } else {
            $breakStartsAt           = clone $this->getStartsAt();
            $breakWithOffsetStartsAt = clone $this->getStartsAt();
            $breakEndsAt             = clone $this->getStartsAt();
            $breakWithOffsetEndsAt   = clone $this->getStartsAt();
        }
        
        $this->breakStartsAt = $breakStartsAt;
        $this->breakEndsAt = $breakEndsAt;
        $this->breakWithOffsetStartsAt = $breakWithOffsetStartsAt;
        $this->breakWithOffsetEndsAt = $breakWithOffsetEndsAt;
        $this->breakProcessed = true;
    }

    /**
     * @return SLN_DateTime
     */
    public function getBreakStartsAt()
    {
        $this->processBreakInfo();

        return $this->breakStartsAt;
    }

    /**
     * @return SLN_DateTime
     */
    public function getBreakEndsAt()
    {
        $this->processBreakInfo();

        return $this->breakEndsAt;
    }

    /**
     * @return SLN_DateTime
     */
    public function getBreakWithOffsetStartsAt()
    {
        $this->processBreakInfo();

        return $this->breakWithOffsetStartsAt;
    }

    /**
     * @return SLN_DateTime
     */
    public function getBreakWithOffsetEndsAt()
    {
        $this->processBreakInfo();

        return $this->breakWithOffsetEndsAt;
    }

    /**
     * @return array
     */
    public function toArray()
    {
        if(is_object($this->data['attendant'])){
            $attendant = $this->data['attendant']->getId();
        }elseif(is_array($this->data['attendant']) || (isset($this->data['attendant']) && $this->data['service']->isMultipleAttendantsForServiceEnabled())){
            // Any array, even if the service no longer needs several: never save the objects
            $attendant = SLN_Wrapper_Attendant::getArrayAttendantsValue('getId', $this->data['attendant']);
        }else{
            $attendant = $this->data['attendant'];
        }
        return array(
            'attendant' => $attendant,
            'service' => $this->data['service']->getId(),
            'is_secondary' => $this->data['service']->isSecondary() ? 1 : 0,
            'duration' => $this->data['duration']->format('H:i'),
            'break_duration' => $this->data['break_duration']->format('H:i'),
            'break_duration_data' => $this->data['break_duration_data'],
            'start_date' => $this->data['starts_at']->format('Y-m-d'),
            'start_time' => $this->data['starts_at']->format('H:i'),
            'price' => floatval($this->data['price']),
            'exec_order' => intval($this->data['exec_order']),
	        'is_parallel_exec' => $this->getParallelExec() ? 1 : 0,
            'count' => $this->getCountServices(),
            'resource' => $this->getResource() ? $this->getResource()->getId() : '',
            'resource_title' => $this->getResource() ? $this->getResource()->getTitle() : '',
        );
    }

    public function __toString()
    {
        return $this->getService()->__toString();
    }
}
