<?php
/**
 * @var SLN_Plugin          $plugin
 * @var SLN_Wrapper_Booking $booking
 */
echo 
__('Hi ','sln') . $booking->getFirstname() . ' ' . $booking->getLastname()

. __('don\'t forget your reservation at ','sln'). $plugin->getSettings()->getSalonName()
. __(' on ','sln') . $plugin->format()->date($booking->getDate()) 
. __(' at ','sln') . $plugin->format()->time($booking->getTime())
. __(' Booking ID ','sln') .$booking->getId();
