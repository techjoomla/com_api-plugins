<?php
/**
 * @package     Joomla.Administrator
 * @subpackage  com_trading
 *
 * @copyright   Copyright (C) 2005 - 2014 Open Source Matters, Inc. All rights reserved.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */
// No direct access.
defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\User\User;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Filesystem\File;
use Joomla\CMS\Uri\Uri;
use Joomla\CMS\Form\Form;
use Joomla\CMS\User\UserHelper;
use Joomla\CMS\Access\Access;

// Load com_users language file
$language = Factory::getLanguage();
$language->load('com_users');
$language->load('com_users', JPATH_SITE, 'en-GB', true);
$language->load('com_users', JPATH_ADMINISTRATOR, 'en-GB', true);
jimport('joomla.filesystem.file');
jimport('joomla.filesystem.folder');

// Joomla 4 and later load the com_users models from their namespace
if (version_compare(JVERSION, '4.0', '<'))
{
	require_once JPATH_ROOT . '/administrator/components/com_users/models/users.php';
}

/**
 * User Api.
 *
 * @package     Joomla.Administrator
 * @subpackage  com_api
 *
 * @since       1.0
 */
class UsersApiResourceUsers extends ApiResource
{
	/**
	 * Get the user who was authenticated by com_api.
	 *
	 * @return JUser  A guest user object when the request has no valid key
	 */
	protected function getCaller()
	{
		$caller = $this->plugin->get('user');

		return (is_object($caller) && !empty($caller->id)) ? $caller : new User;
	}

	/**
	 * Check a com_users permission, the same way as the Joomla user manager does.
	 *
	 * core.manage is always needed too, because groups such as Author and Editor
	 * inherit core.create and core.edit from the global permissions.
	 *
	 * @param   string  $action  Permission name, for example core.edit
	 *
	 * @return boolean
	 */
	protected function canManageUsers($action = 'core.manage')
	{
		$caller = $this->getCaller();

		return $caller->id && $caller->authorise('core.manage', 'com_users') && $caller->authorise($action, 'com_users');
	}

	/**
	 * Check whether the caller may edit or delete the given account.
	 *
	 * @param   integer  $userId  Id of the account
	 * @param   string   $action  Permission needed for the accounts of other users
	 *
	 * @return boolean
	 */
	protected function canChangeUser($userId, $action)
	{
		$caller = $this->getCaller();

		if (!$caller->id)
		{
			return false;
		}

		if ((int) $caller->id === (int) $userId)
		{
			return true;
		}

		if (!$this->canManageUsers($action))
		{
			return false;
		}

		// Only a Super User may change another Super User
		return $caller->authorise('core.admin') || !Access::check((int) $userId, 'core.admin');
	}

	/**
	 * Get the id of the account named in the request.
	 *
	 * @param   array  $data  Request data
	 *
	 * @return integer  0 when there is no such account
	 */
	protected function getRequestedUserId($data)
	{
		if (!empty($data['user_id']))
		{
			return is_numeric($data['user_id']) ? (int) $data['user_id'] : 0;
		}

		if (!empty($data['username']) && is_string($data['username']))
		{
			return (int) UserHelper::getUserId($data['username']);
		}

		return 0;
	}

	/**
	 * Function delete for user record.
	 *
	 * @return void
	 */
	public function delete()
	{
		$eobj         = new stdClass;
		$eobj->status = false;
		$eobj->id     = 0;

		// Get values passed in the url
		$data = Factory::getApplication()->input->getArray(array());

		// Not given username or user_id to delete the user
		if (!isset($data['username']) && !isset($data['user_id']))
		{
			$eobj->code    = '400';
			$eobj->message = Text::_('PLG_API_USERS_REQUIRED_DATA_EMPTY_MESSAGE');
			$this->plugin->setResponse($eobj);

			return;
		}

		$userId = $this->getRequestedUserId($data);

		if (!$this->canChangeUser($userId, 'core.delete'))
		{
			ApiError::raiseError(403, Text::_('JERROR_ALERTNOAUTHOR'));
		}

		$user = $userId ? User::getInstance($userId) : new User;

		// Joomla does not allow Super Users to delete their own account
		if ($user->id && $user->id == $this->getCaller()->id && $user->authorise('core.admin'))
		{
			ApiError::raiseError(403, Text::_('JERROR_ALERTNOAUTHOR'));
		}

		if ($user->id && $user->delete())
		{
			$eobj->status  = true;
			$eobj->id      = $userId;
			$eobj->code    = '200';
			$eobj->message = Text::_('COM_USERS_USERS_N_ITEMS_DELETED_1');
		}
		else
		{
			$eobj->code    = '400';
			$eobj->message = Text::_('COM_USERS_USER_NOT_FOUND');
		}

		$this->plugin->setResponse($eobj);
	}

	/**
	 * Function for edit user record.
	 *
	 * @return void
	 */
	public function put()
	{
		$eobj         = new stdClass;
		$eobj->status = false;
		$eobj->id     = 0;

		// Get values passed in the url
		$data = Factory::getApplication()->input->getArray(array());

		// Not given username or user_id to edit the details of user
		if (!isset($data['username']) && !isset($data['user_id']))
		{
			$eobj->code    = '400';
			$eobj->message = Text::_('PLG_API_USERS_REQUIRED_DATA_EMPTY_MESSAGE');
			$this->plugin->setResponse($eobj);

			return;
		}

		$userId = $this->getRequestedUserId($data);

		if (!$this->canChangeUser($userId, 'core.edit'))
		{
			ApiError::raiseError(403, Text::_('JERROR_ALERTNOAUTHOR'));
		}

		$user = $userId ? Factory::getUser($userId) : new User;

		// Given username or user_id not exist
		if (!$user->id)
		{
			$eobj->code    = '400';
			$eobj->message = Text::_('COM_USERS_USER_NOT_FOUND');
			$this->plugin->setResponse($eobj);

			return;
		}

		// Only the fields the caller may change are used. All other request values are ignored.
		$data = array_intersect_key($data, array_flip($this->getEditableFields($user)));

		if (!empty($data['password']) && !isset($data['password2']))
		{
			$data['password2'] = '';
		}

		// Bind and save the data
		if (!$user->bind($data) || !$user->save())
		{
			// User details are not updated
			$eobj->code    = '400';
			$eobj->message = $user->getError();
			$this->plugin->setResponse($eobj);

			return;
		}

		// Record updated successfully
		$eobj->status  = true;
		$eobj->id      = $userId;
		$eobj->code    = '200';
		$eobj->message = Text::_('PLG_API_USERS_ACCOUNT_EDITED_SUCCESSFULLY_MESSAGE');
		$this->plugin->setResponse($eobj);
	}

	/**
	 * Get the names of the fields the caller may change in the given account.
	 *
	 * @param   JUser  $user  Account to be changed
	 *
	 * @return array
	 */
	protected function getEditableFields($user)
	{
		$caller = $this->getCaller();
		$isSelf = $caller->id == $user->id;
		$fields = array('name', 'email', 'password', 'password2');

		if ($this->canManageUsers('core.edit') || ComponentHelper::getParams('com_users')->get('change_login_name'))
		{
			$fields[] = 'username';
		}

		if (!$isSelf && $this->canManageUsers('core.edit.state'))
		{
			$fields[] = 'block';
		}

		// Groups decide what a user may do, so only a Super User may change them
		if (!$isSelf && $caller->authorise('core.admin'))
		{
			$fields[] = 'groups';
		}

		return $fields;
	}

	/**
	 * Function to create a user record.
	 *
	 * @return void
	 */
	public function post()
	{
		$app  = Factory::getApplication();
		$data = array();

		$data['username']   = $app->input->get('username', '', 'STRING');
		$data['password']   = $app->input->get('password', '', 'STRING');
		$data['name']       = $app->input->get('name', '', 'STRING');
		$data['email']      = $app->input->get('email', '', 'STRING');
		$data['profile_id'] = $app->input->get('profile_id', 1, 'INT');

		$eobj         = new stdClass;
		$eobj->status = false;
		$eobj->id     = 0;
		$eobj->code   = '403';

		if ($data['username'] == '' || $data['password'] == '' || $data['name'] == '' || $data['email'] == '')
		{
			$eobj->message = Text::_('PLG_API_USERS_REQUIRED_DATA_EMPTY_MESSAGE');
			$this->plugin->setResponse($eobj);

			return;
		}

		$message = Text::_('PLG_API_USERS_ACCOUNT_CREATED_SUCCESSFULLY_MESSAGE');

		if ($this->canManageUsers('core.create'))
		{
			// A user manager creates the account. The name "enabled" is kept for existing apps, but 1 means blocked.
			$error = $this->createUser($data, $app->input->get('enabled', 1, 'INT'));
		}
		elseif (ComponentHelper::getParams('com_users')->get('allowUserRegistration'))
		{
			$error = $this->registerUser($data, $message);
		}
		else
		{
			$error = Text::_('PLG_API_USERS_REGISTRATION_DISABLED_MESSAGE');
		}

		$userId = $error ? 0 : (int) UserHelper::getUserId($data['username']);

		if (!$userId)
		{
			$eobj->message = $error;
			$this->plugin->setResponse($eobj);

			return;
		}

		$this->setupEasysocialUser($userId, $data['profile_id']);

		$eobj->status  = true;
		$eobj->id      = $userId;
		$eobj->code    = '200';
		$eobj->message = $message;
		$this->plugin->setResponse($eobj);
	}

	/**
	 * Create an account for a user manager.
	 *
	 * @param   array    $data   Checked request data
	 * @param   integer  $block  1 to create a blocked account
	 *
	 * @return string  Error message, empty on success
	 */
	protected function createUser($data, $block)
	{
		$user   = new User;
		$values = array(
			'username'  => $data['username'],
			'name'      => $data['name'],
			'email'     => $data['email'],
			'password'  => $data['password'],
			'password2' => $data['password'],
			'block'     => $block ? 1 : 0,
			'groups'    => array(ComponentHelper::getParams('com_users')->get('new_usertype', 2))
		);

		return ($user->bind($values) && $user->save()) ? '' : $user->getError();
	}

	/**
	 * Register an account with the Joomla registration model.
	 *
	 * Joomla applies its own activation, user group and email settings.
	 *
	 * @param   array   $data      Checked request data
	 * @param   string  &$message  Message for the user, changed when the account must be activated
	 *
	 * @return string  Error message, empty on success
	 */
	protected function registerUser($data, &$message)
	{
		if (UserHelper::getUserId($data['username']))
		{
			return Text::_('COM_USERS_REGISTER_USERNAME_MESSAGE');
		}

		if (version_compare(JVERSION, '4.0', '<'))
		{
			require_once JPATH_SITE . '/components/com_users/models/registration.php';
			Form::addFormPath(JPATH_SITE . '/components/com_users/models/forms');
			Form::addFieldPath(JPATH_SITE . '/components/com_users/models/fields');

			$model = new UsersModelRegistration;
		}
		else
		{
			Form::addFormPath(JPATH_SITE . '/components/com_users/forms');

			$model = Factory::getApplication()->bootComponent('com_users')->getMVCFactory()
				->createModel('Registration', 'Site', array('ignore_request' => true));
		}

		$result = $model->register(
			array(
				'username'  => $data['username'],
				'name'      => $data['name'],
				'email1'    => $data['email'],
				'password1' => $data['password']
			)
		);

		if ($result === false)
		{
			$error = $model->getError();

			if (!UserHelper::getUserId($data['username']))
			{
				return $error ? $error : Text::_('PLG_API_USERS_BAD_REQUEST_MESSAGE');
			}

			// The account exists, but Joomla could not send the email
			$message = $error;
		}
		elseif ($result === 'useractivate')
		{
			$message = Text::_('COM_USERS_REGISTRATION_COMPLETE_ACTIVATE');
		}
		elseif ($result === 'adminactivate')
		{
			$message = Text::_('COM_USERS_REGISTRATION_COMPLETE_VERIFY');
		}

		return '';
	}

	/**
	 * Set the EasySocial profile type, profile and badge of a new user.
	 *
	 * @param   integer  $userId     Id of the new user
	 * @param   integer  $profileId  Requested EasySocial profile type
	 *
	 * @return void
	 */
	protected function setupEasysocialUser($userId, $profileId)
	{
		$foundry = JPATH_ADMINISTRATOR . '/components/com_easysocial/includes/foundry.php';

		if (!File::exists($foundry) || !ComponentHelper::isEnabled('com_easysocial', true))
		{
			return;
		}

		require_once $foundry;

		$profiles = FD::model('profiles');

		foreach ($profiles->getAllProfiles() as $profile)
		{
			// Profile types that are closed for registration can not be chosen
			if ($profile->id == $profileId && (!isset($profile->registration) || $profile->registration))
			{
				$profiles->updateUserProfile($userId, $profileId);
			}
		}

		$this->createEsprofile($userId);

		// Assign badge for the person.
		$badge = FD::badges();
		$badge->log('com_easysocial', 'registration.create', $userId, Text::_('COM_EASYSOCIAL_REGISTRATION_BADGE_REGISTERED'));
	}

	/**
	 * Function get for users record.
	 *
	 * @return void
	 */
	public function get()
	{
		$id = Factory::getApplication()->input->get('id');

		// If we have an id try to fetch the user
		if ($id)
		{
			$user = User::getInstance($id);

			if (!$user->id)
			{
				$this->plugin->setResponse($this->getErrorResponse(404, Text::_('PLG_API_USERS_USER_NOT_FOUND_MESSAGE')));

				return;
			}

			$this->plugin->setResponse($this->getVisibleUser($user));

			return;
		}

		// Only user managers may see the list of all users
		if (!$this->canManageUsers())
		{
			ApiError::raiseError(403, Text::_('JERROR_ALERTNOAUTHOR'));
		}

		if (version_compare(JVERSION, '4.0', '<'))
		{
			$model = new UsersModelUsers;
		}
		else
		{
			$model = Factory::getApplication()->bootComponent('com_users')->getMVCFactory()->createModel('Users', 'Administrator');
		}

		$users = $model->getItems();
		$users = is_array($users) ? $users : array();

		foreach ($users as $k => $v)
		{
			unset($v->password, $v->activation, $v->otpKey, $v->otep);
		}

		$this->plugin->setResponse($users);
	}

	/**
	 * Get the user details the caller may see.
	 *
	 * @param   JUser  $user  Requested user
	 *
	 * @return stdClass
	 */
	protected function getVisibleUser($user)
	{
		$fields = array('id', 'name');

		// Password hash, activation code and two factor keys are never returned
		if ($user->id == $this->getCaller()->id || $this->canManageUsers())
		{
			$fields = array(
				'id', 'name', 'username', 'email', 'block', 'sendEmail', 'registerDate',
				'lastvisitDate', 'params', 'groups', 'guest', 'lastResetTime', 'resetCount', 'requireReset'
			);
		}

		$result = new stdClass;

		foreach ($fields as $field)
		{
			$result->$field = $user->get($field);
		}

		return $result;
	}

	/**
	 * Function create easysocial profile.
	 *
	 * @return user obj
	 */
	public function createEsprofile($log_user)
	{
		$obj = new stdClass();

		if (ComponentHelper::isEnabled('com_easysocial', true))
		{
			$app    = Factory::getApplication();

			$epost = $app->input->get('fields', '', 'ARRAY');

			require_once JPATH_ADMINISTRATOR.'/components/com_easysocial/includes/foundry.php';

			// Get all published fields apps that are available in the current form to perform validations
			$fieldsModel = FD::model('Fields');

			// Get current user.
			$my = FD::user($log_user);

			// Only fetch relevant fields for this user.
			$options = array( 'profile_id' => $my->getProfile()->id, 'data' => true, 'dataId' => $my->id, 'dataType' => SOCIAL_TYPE_USER, 'visible' => SOCIAL_PROFILES_VIEW_EDIT, 'group' => SOCIAL_FIELDS_GROUP_USER );

			$fields = $fieldsModel->getCustomFields($options);

			$epost = $this->create_field_arr($fields,$epost);

			// Load json library.
			$json = FD::json();

			// Initialize default registry
			$registry = FD::registry();

			// Get disallowed keys so we wont get wrong values.
			$disallowed = array( FD::token() , 'option' , 'task' , 'controller' );

			// Process $_POST vars
			foreach ($epost as $key => $value) {

				if (!in_array($key, $disallowed)) {

					if (is_array($value) && $key != 'es-fields-11') {
						$value  = $json->encode( $value );
					}

					$registry->set($key, $value);
				}
			}

			// Convert the values into an array.
			$data = $registry->toArray();

			// Perform field validations here. Validation should only trigger apps that are loaded on the form
			// @trigger onRegisterValidate
			$fieldsLib	= FD::fields();

			// Get the general field trigger handler
			$handler = $fieldsLib->getHandler();

			// Build arguments to be passed to the field apps.
			$args = array( $data , &$my );

			// Ensure that there is no errors.
			// @trigger onEditValidate
			//$errors = $fieldsLib->trigger( 'onEditValidate' , SOCIAL_FIELDS_GROUP_USER , $fields , $args, array( $handler, 'validate' ) );

			// Bind the my object with appropriate data.
			$my->bind($data);

			// Save the user object.
			$sval = $my->save();

			// Reconstruct args
			$args 		= array(&$data, &$my);

			// @trigger onEditAfterSave
			$fieldsLib->trigger( 'onRegisterAfterSave' , SOCIAL_FIELDS_GROUP_USER , $fields , $args );

			// Bind custom fields for the user.
			$my->bindCustomFields($data);

			// Reconstruct args
			$args = array(&$data, &$my);

			// @trigger onEditAfterSaveFields
			$fieldsLib->trigger( 'onEditAfterSaveFields' , SOCIAL_FIELDS_GROUP_USER , $fields , $args );

			if($sval)
			{
				$obj->success = 1;
				$obj->message = Text::_('PLG_API_USERS_PROFILE_CREATED_SUCCESSFULLY_MESSAGE');
			}
			else
			{
				$obj->success = 0;
				$obj->message = Text::_( 'PLG_API_USERS_UNABLE_CREATE_PROFILE_MESSAGE' );
			}

		}
		else
		{
			$obj->success = 0;
			$obj->message = Text::_( 'PLG_API_USERS_EASYSOCIAL_NOT_INSTALL_MESSAGE');
		}

		return $obj;

	}

	//create field array as per easysocial
	public function create_field_arr($fields,$post)
	{
		$fld_data = array();
		$app = Factory::getApplication();

		require_once JPATH_SITE.'/plugins/api/easysocial/libraries/uploadHelper.php';
		//for upload photo
		 if(!empty($_FILES['avatar']['name']))
			{
				$upload_obj = new EasySocialApiUploadHelper();

				$phto_obj = $upload_obj->ajax_avatar($_FILES['avatar']);
				$avtar_pth = $phto_obj['temp_path'];
				$avtar_scr = $phto_obj['temp_uri'];
				$avtar_typ = 'upload';
				$avatar_file_name = $_FILES['avatar']['name']; 
			}

		foreach($fields as $field)
		{
			$fobj = new stdClass();
			$fullname = $app->input->get('name', '', 'STRING');
			$fld_data['first_name'] = $app->input->get('name', '', 'STRING');
			

			$fobj->first = $fld_data['first_name'];
			$fobj->middle = '';
			$fobj->last = '';
			$fobj->name = $fullname;
			switch($field->unique_key)
			{
				case 'HEADER': break;

				case 'JOOMLA_FULLNAME':	$fld_data['es-fields-'.$field->id] = $fobj;
								break;
				case 'JOOMLA_USERNAME':	$fld_data['es-fields-'.$field->id] = $app->input->get('username', '', 'STRING');
								break;
				case 'JOOMLA_PASSWORD':	$fld_data['es-fields-'.$field->id] = $app->input->get('password', '', 'STRING');
								break;
				case 'JOOMLA_EMAIL':	$fld_data['es-fields-'.$field->id] = $app->input->get('email', '', 'STRING');
								break;
				case 'AVATAR':	if(isset($avtar_scr)){
									$fld_data['es-fields-'.$field->id] = Array
										(
											'source' =>$avtar_scr,
											'path' =>$avtar_pth,
											'data' => '',
											'type' => $avtar_typ,
											'name' => $avatar_file_name
										);
									}
								break;
			}
		}
		return $fld_data;
	}
}
