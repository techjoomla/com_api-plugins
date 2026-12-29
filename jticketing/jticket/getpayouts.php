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

require_once JPATH_ADMINISTRATOR.'/components/com_jticketing/models/mypayouts.php';

/**
 * Class for getting user events based on user id
 *
 * @package     JTicketing
 * @subpackage  component
 * @since       1.0
 */
class JticketApiResourceGetPayouts extends ApiResource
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

		// The JTicketing helpers put this text in their queries as it is
		$search = Factory::getDbo()->escape($input->get('search', '', 'STRING'));
		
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
			$eventdatapaid        = $jticketingmainhelper->getMypayoutData();
		}
		else
		{	
			$eventdatapaid        = $jticketingmainhelper->getMypayoutData($userid,$search);																				
		}
				
		$db = Factory::getDbo();
		$db->setQuery($eventdatapaid);
		$obj_merged = $db->loadObjectlist();	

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
