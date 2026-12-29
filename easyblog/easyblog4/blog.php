<?php
/**
 * @package API plugins
 * @copyright Copyright (C) 2009 2014 Techjoomla, Tekdi Technologies Pvt. Ltd. All rights reserved.
 * @license GNU GPLv2 <http://www.gnu.org/licenses/old-licenses/gpl-2.0.html>
 * @link http://www.techjoomla.com
*/

defined('_JEXEC') or die( 'Restricted access' );
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Uri\Uri;

jimport( 'simpleschema.easyblog.category' );
jimport( 'simpleschema.easyblog.person' );
jimport( 'simpleschema.easyblog.blog.post' );

require_once( EBLOG_HELPERS . '/date.php' );
require_once( EBLOG_HELPERS . '/string.php' );
require_once( EBLOG_CLASSES . '/adsense.php' );

//for image upload
require_once( EBLOG_CLASSES . '/mediamanager.php' );
require_once( EBLOG_HELPERS . '/image.php' );
require_once( EBLOG_CLASSES . '/easysimpleimage.php' );
require_once( EBLOG_CLASSES . '/mediamanager/local.php' );
require_once( EBLOG_CLASSES . '/mediamanager/types/image.php' );

class EasyblogApiResourceBlog extends ApiResource
{

	public function __construct( &$ubject, $config = array()) {
		parent::__construct( $ubject, $config = array() );
	}

	/**
	 * Can the logged in user do this with the given post?
	 *
	 * @param   integer  $owner  user id of the author of the post, 0 for a new post
	 * @param   string   $rule   EasyBlog permission needed for the own posts, add_entry or delete_entry
	 *
	 * @return  boolean
	 */
	private function isAllowed($owner, $rule)
	{
		$user = $this->plugin->get('user');

		if (empty($user->id))
		{
			return false;
		}

		$rules = EasyBlogACLHelper::getRuleSet()->rules;

		// Admins and moderators can manage the posts of everybody
		if ($user->authorise('core.admin') || !empty($rules->moderate_entry))
		{
			return true;
		}

		return !empty($rules->$rule) && (!$owner || $owner == $user->id);
	}

	/**
	 * Users who are not allowed to publish can only save the post for approval
	 *
	 * @param   integer  $published  state asked by the user
	 *
	 * @return  integer
	 */
	private function getAllowedState($published)
	{
		$rules = EasyBlogACLHelper::getRuleSet()->rules;

		// 0 = unpublished, 3 = draft, 4 = waiting for approval, everything else gets visible on the site
		if (in_array((int) $published, array(0, 3, 4)) || !empty($rules->publish_entry) || $this->plugin->get('user')->authorise('core.admin'))
		{
			return (int) $published;
		}

		return defined('POST_ID_PENDING') ? POST_ID_PENDING : 0;
	}

	public function delete()
	{
	$this->plugin->setResponse($this->delete_blog());
	}
	public function post()
	{    	
		$input = Factory::getApplication()->input;
		$blog = EasyBlogHelper::getTable( 'Blog', 'Table' );
		$post = $input->post->getArray(array());
		$log_user = $this->plugin->get('user')->id;
		$createTag = array();
		$res = new stdClass;
	
		// When a post is edited, check its real author
		$id    = isset($post['id']) ? (int) $post['id'] : 0;
		$owner = $log_user;

		if ($id)
		{
			$blog->load($id);
			$owner = (int) $blog->created_by;
		}

		if (($id && !$blog->id) || !$this->isAllowed($id ? $owner : 0, 'add_entry'))
		{
			ApiError::raiseError(403, Text::_('JERROR_ALERTNOAUTHOR'));
		}

		// The post is already loaded, do not let the request point to another one
		unset($post['id']);

		//code for upload
		$blog->bind($post,true);

		$blog->permalink = str_replace('+','-',$blog->title);
		//for publish unpublish blog.
		$blog->published = $this->getAllowedState($post['published']);
		//create tags for blog
		$createTag = $post['tags'];
		
		//$blog->write_content = 1;
		//$blog->write_content_hidden = 1;
		
		// The author does not change when an admin edits the post
		$blog->created_by = $owner;

		$blog->created = date("Y-m-d h:i:s");
		$blog->publish_up = date("Y-m-d h:i:s");
		
		//$blog->created = EasyBlogHelper::getDate();
		//get date from app
		//$blog->publish_up = EasyBlogHelper::getDate();
		

			if (!$blog->store()) {
				$this->plugin->setResponse( $this->getErrorResponse(404, $blog->getError()) );
				return;
			}
		//create tags for blog called the function	
		$blog->processTags( $createTag, 1 );
		$blog->processTrackbacks();
			//$item = EasyBlogHelper::getHelper( 'SimpleSchema' )->mapPost($blog, '<p><br><pre><a><blockquote><strong><h2><h3><em><ul><ol><li>');
			$scm_obj = new EasyBlogSimpleSchema_4();
			$item = $scm_obj->mapPost($blog,'', 100, array('text'));

			$this->plugin->setResponse( $item );
   	   
	}
	
	public function get() {
		$input = Factory::getApplication()->input;
		$model = EasyBlogHelper::getModel( 'Blog' );
		$config = EasyBlogHelper::getConfig();
		$id = $input->get('id', null, 'INT');

		// If we have an id try to fetch the user
		$blog = EasyBlogHelper::getTable( 'Blog' );
		$blog->load( $id );
		
		if (!$id) 
		{
			$this->plugin->setResponse( $this->getErrorResponse(404, Text::_( 'PLG_API_EASYBLOG_BLOG_ID_MESSAGE' )) );
			return;
		}
				
		if (!$blog->id) 
		{
			$this->plugin->setResponse( $this->getErrorResponse(404, Text::_( 'PLG_API_EASYBLOG_BLOG_NOT_FOUND_MESSAGE' )) );
			return;
		}

		//$item = EasyBlogHelper::getHelper( 'SimpleSchema' )->mapPost($blog, '<p><br><pre><a><blockquote><strong><h2><h3><em><ul><ol><li><iframe>');
		$scm_obj = new EasyBlogSimpleSchema_4();
		$item = $scm_obj->mapPost($blog, '<p><br><pre><a><blockquote><strong><h2><h3><em><ul><ol><li><iframe>');
		
		$item->isowner = ( $blog->created_by == $this->plugin->get('user')->id )?true:false;
		$item->allowcomment = $blog->allowcomment;

        $item->allowsubscribe = $blog->subscription;

		// Tags
		$modelPT	= EasyBlogHelper::getModel( 'PostTag' );
		$item->tags = $modelPT->getBlogTags($blog->id);
		
		//created by vishal - for show extra images
		//$item->text = preg_replace('/"images/i', '"'.Uri::root().'images', $item->text );
		$item->text = str_replace('href="','href="'.Uri::root(),$item->text);
		$item->text = str_replace('src="','src="'.Uri::root(),$item->text);
				
		$this->plugin->setResponse( $item );
	}
	public function delete_blog()
	{		
		$app = Factory::getApplication();
		$id = $app->input->get('id',0,'INT');
		$blog = EasyBlogHelper::getTable( 'Blog', 'Table' );
		$blog->load( $id );
		$res = new stdClass;

		if(!$blog->id || !$id)
		{
			$res->status =0;	
			$res->message=Text::_( 'PLG_API_EASYBLOG_BLOG_NOT_EXISTS_MESSAGE' );
			return $res;	
		}
		else
		{
			if (!$this->isAllowed((int) $blog->created_by, 'delete_entry'))
			{
				ApiError::raiseError(403, Text::_('JERROR_ALERTNOAUTHOR'));
			}

			$val = $blog->delete($id);
			$res->status = $val;
			$res->message=Text::_( 'PLG_API_EASYBLOG_DELETE_MESSAGE' );
			return $res;
		}	
	}	
}
