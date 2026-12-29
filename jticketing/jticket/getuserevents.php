<?php
/**
 * @version    SVN: <svn_id>
 * @package    JTicketing
 * @author     Techjoomla <extensions@techjoomla.com>
 * @copyright  Copyright (c) 2009-2015 TechJoomla. All rights reserved.
 * @license    GNU General Public License version 2 or later.
 */

defined('_JEXEC') or die;

use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Uri\Uri;

/**
 * Class for getting user events based on user id
 *
 * @package     JTicketing
 * @subpackage  component
 * @since       1.0
 */
class JticketApiResourceGetuserevents extends ApiResource
{
	/**
	 * Get Event data
	 *
	 * @return  json user list
	 *
	 * @since   1.0
	 */
	public function get()
	{
		$com_params  = ComponentHelper::getParams('com_jticketing');
		$integration = $com_params->get('integration');
		$input       = Factory::getApplication()->input;
		$lang      = Factory::getLanguage();
		$extension = 'com_jticketing';
		$base_dir  = JPATH_SITE;
		$lang->load($extension, $base_dir);

		// The JTicketing helpers put this text in their queries as it is
		$search = Factory::getDbo()->escape($input->get('search', '', 'STRING'));

		// Never trust the user id of the request, others can only read their own data
		$requested = $input->get('userid', 0, 'INT');
		$userid    = $this->plugin->getAllowedUserId($requested);

		// Show everything only when no other user was asked for
		$showAll   = $this->plugin->canAccessAllEvents() && (!$requested || $requested == $this->plugin->get('user')->id);
		
		$obj_merged = array();

		// $userid = $this->plugin->get('user')->id;

		if (empty($userid))
		{
			$obj = new stdClass;
			$obj->success = 0;
			$obj->message = Text::_("COM_JTICKETING_INVALID_USER");
			$this->plugin->setResponse($obj);

			return;
		}

		$jticketingmainhelper = new jticketingmainhelper;
		// If user is in allowed user to access APP show all events to that user
		if ($showAll)
		{
			$eventdatapaid        = $jticketingmainhelper->GetUserEventsAPI();
		}
		else
		{			
			$eventdatapaid        = $jticketingmainhelper->GetUserEventsAPI($userid, '', $search);		
		}

		$eveidarr = array();

		if ($eventdatapaid)
		{
			foreach ($eventdatapaid as &$eventdata1)
			{
				$eveidarr[] = $eventdata1->id;

				if (isset($eventdata1->avatar))
				{
					$eventdata1->avatar = $eventdata1->avatar;
				}
				else
				{
					$eventdata1->avatar = '';
				}

				$eventdata1->totaltickets = $jticketingmainhelper->GetTicketcount($eventdata1->id);

				if (empty($eventdata1->totaltickets))
				{
					$eventdata1->totaltickets = 0;
				}

				$return                = $jticketingmainhelper->getTimezoneString($eventdata1->id);
				$sdate = date_create($return['startdate']);								
				$syear = substr(date_format($sdate, 'D, jS M Y'),14);
				$smonth = substr(date_format($sdate, 'D, jS M Y'),10);
				$sday = substr(date_format($sdate, 'D, jS M Y'),5);				

				$edate = date_create($return['enddate']);
				$eyear = substr(date_format($edate, 'D, jS M Y'),14);
				$emonth = substr(date_format($edate, 'D, jS M Y'),10);
				$eday = substr(date_format($edate, 'D, jS M Y'),5);

				if($syear == $eyear){
						$start = substr(date_format($sdate, 'D, jS M Y'),0,13);						
						$eventdata1->startdate = $start;
						$eventdata1->enddate   = date_format($edate, 'D, jS M Y');	
				} 
				if($smonth == $emonth) {									
						$start = substr(date_format($sdate, 'D, jS M Y'),0,9);												
						$eventdata1->startdate = $start;
						$eventdata1->enddate   = date_format($edate, 'D, jS M Y');
				} 
				if($sday == $eday) {
						$eventdata1->startdate = date_format($sdate, 'D, jS M Y');
						$eventdata1->enddate   = date_format($edate, 'D, jS M Y');
				}
				if($syear != $eyear) {
						$eventdata1->startdate = date_format($sdate, 'D, jS M Y');
						$eventdata1->enddate   = date_format($edate, 'D, jS M Y');
				}				
				$datetoshow            = $return['startdate'] . '-' . $return['enddate'];

				if (!empty($return['eventshowtimezone']))
				{
					$datetoshow .= $return['eventshowtimezone'];
				}
			}
		}

		$eventdataunpaid = $jticketingmainhelper->GetUser_unpaidEventsAPI('', $userid, $eveidarr, $search);

		if ($eventdataunpaid)
		{
			foreach ($eventdataunpaid as &$eventdata3)
			{
				$eventdata3->totaltickets = $jticketingmainhelper->GetTicketcount($eventdata3->id);

				if (empty($eventdata3->totaltickets))
				{
					$eventdata3->totaltickets = 0;
				}

				$sdate = date_create($eventdata3->startdate);	
				$syear = substr(date_format($sdate, 'D, jS M Y'),14);
				$smonth = substr(date_format($sdate, 'D, jS M Y'),10);
				$sday = substr(date_format($sdate, 'D, jS M Y'),5);	

				$edate = date_create($eventdata3->enddate);
				$eyear = substr(date_format($edate, 'D, jS M Y'),14);
				$emonth = substr(date_format($edate, 'D, jS M Y'),10);
				$eday = substr(date_format($edate, 'D, jS M Y'),5);


				if($syear == $eyear){
						$start = substr(date_format($sdate, 'D, jS M Y'),0,13);						
						$eventdata3->startdate = $start;
						$eventdata3->enddate   = date_format($edate, 'D, jS M Y');	
				}
				if($smonth == $emonth) {									
						$start = substr(date_format($sdate, 'D, jS M Y'),0,9);												
						$eventdata3->startdate = $start;
						$eventdata3->enddate   = date_format($edate, 'D, jS M Y');
				}
				if($sday == $eday) {
						$eventdata3->startdate = date_format($sdate, 'D, jS M Y');
						$eventdata3->enddate   = date_format($edate, 'D, jS M Y');
				}
				if($syear != $eyear) {
						$eventdata3->startdate = date_format($sdate, 'D, jS M Y');
						$eventdata3->enddate   = date_format($edate, 'D, jS M Y');
				}
				$eventdata3->soldtickets = 0;
				$eventdata3->checkin     = 0;
			}
		}

		if ($eventdatapaid and $eventdataunpaid)
		{
			$obj_merged = array_merge((array) $eventdatapaid, (array) $eventdataunpaid);
		}
		elseif ($eventdatapaid and empty($eventdataunpaid))
		{
			$obj_merged = $eventdatapaid;
		}
		elseif ($eventdataunpaid and empty($eventdatapaid))
		{
			$obj_merged = $eventdataunpaid;
		}

		$obj = new stdClass;

		if ($obj_merged)
		{
			foreach ($obj_merged as &$objmerged)
			{
				if (empty($objmerged->soldtickets))
				{
					$objmerged->soldtickets = 0;
				}

				if (empty($objmerged->totaltickets))
				{
					$objmerged->totaltickets = 0;
				}

				if (isset($objmerged->avatar))
				{
					if ($integration == 2)
					{
						$objmerged->avatar = Uri::base() . 'media/com_jticketing/images/' . $objmerged->avatar;
					}
					else
					{
						$objmerged->avatar = Uri::base() . $objmerged->avatar;
					}
				}
				else
				{
					$eventdata3->avatar = '';
				}

				if (empty($objmerged->checkin))
				{
					$objmerged->checkin = 0;
				}
			}

			$obj->success = "1";
			$obj->data    = $obj_merged;
		}
		else
		{
			$obj->success = "0";
			$obj->message = Text::_("COM_JTICKETING_NO_EVENT_DATA_USER");
		}

		$this->plugin->setResponse($obj);
	}

	/**
	 * Post Method
	 *
	 * @return  void
	 *
	 * @since   1.0
	 */
	public function post()
	{
		$obj          = new stdClass;
		$obj->success = 0;
		$obj->code    = 20;
		$obj->message = Text::_("COM_JTICKETING_SELECT_GET_METHOD");
		$this->plugin->setResponse($obj);
	}

	/**
	 * Put method
	 *
	 * @return  void
	 *
	 * @since   1.0
	 */
	public function put()
	{
		$obj          = new stdClass;
		$obj->success = 0;
		$obj->code    = 20;
		$obj->message = Text::_("COM_JTICKETING_SELECT_GET_METHOD");
		$this->plugin->setResponse($obj);
	}

	/**
	 * Delete method
	 *
	 * @return  void
	 *
	 * @since   1.0
	 */
	public function delete()
	{
		$obj          = new stdClass;
		$obj->success = 0;
		$obj->code    = 20;
		$obj->message = Text::_("COM_JTICKETING_SELECT_GET_METHOD");
		$this->plugin->setResponse($obj);
	}
}
