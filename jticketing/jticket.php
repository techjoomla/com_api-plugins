<?php
/**
 * @version    SVN: <svn_id>
 * @package    JTicketing
 * @author     Techjoomla <extensions@techjoomla.com>
 * @copyright  Copyright (c) 2009-2015 TechJoomla. All rights reserved.
 * @license    GNU General Public License version 2 or later.
 */
defined('_JEXEC') or die( 'Restricted access');

use Joomla\CMS\Plugin\PluginHelper;
use Joomla\Registry\Registry;

/**
 * Base Class for api plugin
 *
 * @package     JTicketing
 * @subpackage  component
 * @since       1.0
 */
class PlgAPIJticket extends ApiPlugin
{
	/**
	 * Jticketing api plugin to load com_api classes
	 *
	 * @param   string  $subject  originalamount
	 * @param   array   $config   coupon_code
	 *
	 * @since   1.0
	 */
	public function __construct($subject, $config = array())
	{
		parent::__construct($subject, $config = array());

		// Load all required helpers.
		$component_path = JPATH_ROOT . '/components/com_jticketing';

		if (!file_exists($component_path))
		{
			return;
		}

		$jticketingmainhelperPath = JPATH_ROOT . '/components/com_jticketing/helpers/main.php';

		if (!class_exists('jticketingmainhelper'))
		{
			JLoader::register('jticketingmainhelper', $jticketingmainhelperPath);
			JLoader::load('jticketingmainhelper');
		}

		$jticketingfrontendhelper = JPATH_ROOT . '/components/com_jticketing/helpers/frontendhelper.php';

		if (!class_exists('jticketingfrontendhelper'))
		{
			JLoader::register('jticketingfrontendhelper', $jticketingfrontendhelper);
			JLoader::load('jticketingfrontendhelper');
		}

		$jteventHelperPath = JPATH_ROOT . '/components/com_jticketing/helpers/event.php';

		if (!class_exists('jteventHelper'))
		{
			JLoader::register('jteventHelper', $jteventHelperPath);
			JLoader::load('jteventHelper');
		}

		ApiResource::addIncludePath(dirname(__FILE__) . '/jticket');
	}

	/**
	 * Is the logged in user allowed to see the data of every event?
	 * True for JTicketing managers and for the users selected in the plugin option "users_allow_access_app".
	 *
	 * @return  boolean
	 *
	 * @since   1.7.3
	 */
	public function canAccessAllEvents()
	{
		$user = $this->get('user');

		if (empty($user->id))
		{
			return false;
		}

		if ($user->authorise('core.admin') || $user->authorise('core.manage', 'com_jticketing'))
		{
			return true;
		}

		$plugin = PluginHelper::getPlugin('api', 'jticket');

		if (empty($plugin->params))
		{
			return false;
		}

		$params  = new Registry($plugin->params);
		$allowed = array_map('intval', (array) $params->get('users_allow_access_app'));

		return in_array((int) $user->id, $allowed, true);
	}

	/**
	 * Is the logged in user allowed to see attendees of this event and to check them in?
	 *
	 * @param   integer  $eventid  event id
	 *
	 * @return  boolean
	 *
	 * @since   1.7.3
	 */
	public function canAccessEvent($eventid)
	{
		$user = $this->get('user');

		if (empty($user->id) || empty($eventid))
		{
			return false;
		}

		if ($this->canAccessAllEvents())
		{
			return true;
		}

		$helper = new jticketingmainhelper;

		return (int) $helper->getEventCreator((int) $eventid) === (int) $user->id;
	}

	/**
	 * User id whose events, sales and payouts can be read in this request.
	 * Only those who can see every event may ask for another user, all others always get their own id.
	 *
	 * @param   integer  $requested  user id sent in the request
	 *
	 * @return  integer
	 *
	 * @since   1.7.3
	 */
	public function getAllowedUserId($requested)
	{
		$user = $this->get('user');

		if (empty($user->id))
		{
			return 0;
		}

		return ($requested && $this->canAccessAllEvents()) ? (int) $requested : (int) $user->id;
	}
}
