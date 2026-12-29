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

/**
 * Class for getting user events based on user id
 *
 * @package     JTicketing
 * @subpackage  component
 * @since       1.0
 */
class JticketApiResourceGetTicketSales extends ApiResource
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
		$obj_merged = array();

		// Never trust the user id of the request, others can only read their own data
		$requested = $input->get('userid', 0, 'INT');
		$userid    = $this->plugin->getAllowedUserId($requested);

		// Show everything only when no other user was asked for
		$showAll   = $this->plugin->canAccessAllEvents() && (!$requested || $requested == $this->plugin->get('user')->id);
		//$obj_merged = array();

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
			$eventdatapaid        = $jticketingmainhelper->getMypayoutDataAPI();
			$obj_merged = $eventdatapaid;
		}
		else
		{	
			$eventid = 84;

			// The helper does not limit the sales to the event owner for every integration, so do it here
			$owners = array(1 => 'b.creator', 2 => 'b.created_by', 3 => 'b.created_by', 4 => 'b.creator_uid');

			if (!isset($owners[(int) $integration]))
			{
				ApiError::raiseError(403, Text::_('JERROR_ALERTNOAUTHOR'));
			}

			$where         = ' AND ' . $owners[(int) $integration] . ' = ' . (int) $userid;
			$eventdatapaid = $jticketingmainhelper->getSalesDataAdmin($userid, $eventid, $where);
						
			$db = Factory::getDbo();
			$db->setQuery($eventdatapaid);
			$results = $db->loadObjectlist();
			$obj_merged = $results;
		}

		$obj = new stdClass;

		if ($obj_merged)
		{
			$obj = $obj_merged;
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
