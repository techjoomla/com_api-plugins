<?php
/**
 * @package    Com_Api
 * @copyright  Copyright (C) 2009-2014 Techjoomla, Tekdi Technologies Pvt. Ltd. All rights reserved.
 * @license    GNU GPLv2 <http://www.gnu.org/licenses/old-licenses/gpl-2.0.html>
 * @link       http://www.techjoomla.com
 */
defined('_JEXEC') or die( 'Restricted access' );
use Joomla\CMS\Factory;
use Joomla\CMS\Table\Table;
use Joomla\CMS\MVC\Model\BaseDatabaseModel;
use Joomla\CMS\Uri\Uri;
use Joomla\CMS\Language\Text;

if (JVERSION < '4.0.0')
{
	BaseDatabaseModel::addIncludePath(JPATH_SITE . '/components/com_content/models/');			
}
else
{
	BaseDatabaseModel::addIncludePath(JPATH_SITE . '/components/com_content/src/Model/');			
	
}

/**
 * Articles Resource
 *
 * @since  3.5
 */
class ArticlesApiResourceArticle extends ApiResource
{
	/**
	 * get Method to get all artcle data
	 *
	 * @return  json
	 *
	 * @since  3.5
	 */
	public function get()
	{
		$this->plugin->setResponse($this->getArticles());
	}

	/**
	 * delete Method to delete article
	 *
	 * @return  json
	 *
	 * @since  3.5
	 */
	public function delete()
	{
		$this->plugin->setResponse(Text::_('PLG_API_ARTICLES_IN_DELETE'));
	}

	/**
	 * getArticles Method to getArticles data
	 *
	 * @return  array
	 *
	 * @since  3.5
	 */
	public function getArticles()
	{
		$app = Factory::getApplication();
		$items = array();
		$article_id = $app->input->get('id', 0, 'INT');
		$catid = $app->input->get('category_id', 0, 'INT');

		// Featured - hide,only,show
		$featured	= $app->input->get('featured', 0, 'INT');
		$created_by	= $app->input->get('created_by', 0, 'INT');
		$search = $app->input->get('search', '', 'STRING');
		$limitstart	= $app->input->get('limitstart', 0, 'INT');
		$limit	= $app->input->get('limit', 0, 'INT');

		$date_filtering	= $app->input->get('date_filtering', '', 'STRING');
		$start_date = $app->input->get('start_date_range', '', 'STRING');
		$end_date = $app->input->get('end_date_range', '', 'STRING');
		$realtive_date = $app->input->get('relative_date', '', 'STRING');

		$listOrder = $app->input->get('listOrder', 'ASC', 'STRING');

		$art_obj = BaseDatabaseModel::getInstance('Articles', 'ContentModel');

		$art_obj->setState('list.direction', $listOrder);

		if ($limit)
		{
			$art_obj->setState('list.start', $limitstart);
			$art_obj->setState('list.limit', $limit);
		}

		// Filter by category
		if ($catid)
		{
			$art_obj->setState('filter.category_id', $catid);
		}

		if ($search)
		{
			$art_obj->setState('list.filter', $search);
		}

		// Filter by auther
		if ($created_by)
		{
			$art_obj->setState('filter.created_by', $created_by);
		}

		// Filter by featured
		if ($featured)
		{
			$art_obj->setState('filter.featured', $featured);
		}

		// Filter by article
		if ($article_id)
		{
			$art_obj->setState('filter.article_id', $article_id);
		}

		// Filtering
		if ($date_filtering)
		{
			$art_obj->setState('filter.date_filtering', $date_filtering);

			if ($date_filtering == 'range')
			{
				$art_obj->setState('filter.start_date_range', $start_date);
				$art_obj->setState('filter.end_date_range', $end_date);
			}
		}

		$rows = $art_obj->getItems();
		$num_articles = $art_obj->getTotal();
		
		foreach ($rows as $subKey => $subArray)
		{
			$data[] = new stdClass;
			$data[$subKey]->id = $subArray->id;
			$data[$subKey]->title = $subArray->title;
			$data[$subKey]->alias = $subArray->alias;
			$data[$subKey]->introtext = $subArray->introtext;
			$data[$subKey]->fulltext = $subArray->fulltext;
			$data[$subKey]->catid = array('catid' => $subArray->catid, 'title' => $subArray->category_title);
			$data[$subKey]->state = $subArray->state;
			$data[$subKey]->created = $subArray->created;
			$data[$subKey]->modified = $subArray->modified;
			$data[$subKey]->publish_up = $subArray->publish_up;
			$data[$subKey]->publish_down = $subArray->publish_down;

			if ($subArray->images)
			{
				$images = json_decode($subArray->images);

				foreach ($images as $key => $value)
				{
					if ($value)  
					{
						$images->$key = Uri::base() . $value;
					}
				}

				$data[$subKey]->images = $images;
			}

			$data[$subKey]->access = $subArray->access;
			$data[$subKey]->featured = $subArray->featured;
			$data[$subKey]->language = $subArray->language;
			$data[$subKey]->hits = $subArray->hits;

			if ($subArray->created_by)
			{
				$data[$subKey]->created_by = array('id' => $subArray->created_by, 'name' => $subArray->author);
			}

			$data[$subKey]->tags = $subArray->tags;		
		}
		$obj = new stdclass;
		$result = new stdClass;

		if ($num_articles > 0)
		{
			$result->results = $data;
			$result->total = $num_articles;
			$obj->success = true;
			$obj->data = $result;
		}
		else
		{
			$obj->success = false;
			$obj->message = Text::_('PLG_API_ARTICLES_ARTICLES_NOT_FOUND');
		}		
		return $obj;
	}

	/**
	 * Post is to create / update article
	 *
	 * @return  Boolean
	 *
	 * @since  3.5
	 */
	public function post()
	{
		$this->plugin->setResponse($this->CreateUpdateArticle());
	}

	/**
	 * CreateUpdateArticle is to create / upadte article
	 *
	 * @return  Bolean
	 *
	 * @since  3.5
	 */
	public function CreateUpdateArticle()
	{
		if (version_compare(JVERSION, '3.0', 'lt'))
		{
			Table::addIncludePath(JPATH_PLATFORM . 'joomla/database/table');
		}

		$obj = new stdclass;

		$app = Factory::getApplication();

		$article_id = $app->input->get('id', 0, 'INT');

		if (empty($app->input->get('title', '', 'STRING')))
		{
			$obj->success = false;
			$obj->message = Text::_('PLG_API_ARTICLES_MISSING_TITLE');

			return $obj;
		}

		if (empty($app->input->get('introtext', '', 'STRING')))
		{
			$obj->success = false;
			$obj->message = Text::_('PLG_API_ARTICLES_MISSING_INTROTEXT');

			return $obj;
		}

		if (empty($app->input->get('catid', '', 'INT')))
		{
			$obj->success = false;
			$obj->message = Text::_('PLG_API_ARTICLES_MISSING_CATEGORY');

			return $obj;
		}

		$user  = $this->plugin->get('user');
		$catid = $app->input->get('catid', 0, 'INT');

		if ($article_id)
		{
			$article = Table::getInstance('content');

			if (!$article->load($article_id))
			{
				ApiError::raiseError(404, Text::_('JGLOBAL_RESOURCE_NOT_FOUND'));
			}

			$this->checkEditAccess($user, $article, $catid);
			$old = clone $article;

			$data = array(
			'title' => $app->input->get('title', '', 'STRING'),
			'alias' => $app->input->get('alias', '', 'STRING'),
			'introtext' => $app->input->get('introtext', '', 'STRING'),
			'fulltext' => $app->input->get('fulltext', '', 'STRING'),
			'state' => $app->input->get('state', '', 'INT'),
			'catid' => $app->input->get('catid', '', 'INT'),
			'publish_up' => $app->input->get('publish_up', '', 'STRING'),
			'publish_down' => $app->input->get('publish_down', '', 'STRING'),
			'language' => $app->input->get('language', '', 'STRING')
			);

			// Bind data
			if (!$article->bind($data))
			{
				$obj->success = false;
				$obj->message = $article->getError();

				return $obj;
			}

			// Without this permission Joomla keeps the current state and publishing dates
			if (!$user->authorise('core.edit.state', 'com_content.article.' . $article_id))
			{
				$article->state = $old->state;
				$article->publish_up = $old->publish_up;
				$article->publish_down = $old->publish_down;
			}
		}
		else
		{
			$this->checkCreateAccess($user, $catid);

			$article = Table::getInstance('content');
			$article->created_by = $user->id;
			$article->title = $app->input->get('title', '', 'STRING');
			$article->alias = $app->input->get('alias', '', 'STRING');
			$article->introtext = $app->input->get('introtext', '', 'STRING');
			$article->fulltext = $app->input->get('fulltext', '', 'STRING');
			$article->state = $app->input->get('state', '', 'INT');
			$article->catid = $app->input->get('catid', '', 'INT');
			$article->publish_up = $app->input->get('publish_up', '', 'STRING');
			$article->publish_down = $app->input->get('publish_down', '', 'STRING');
			$article->language = $app->input->get('language', '', 'STRING');

			// Without this permission the new article stays unpublished
			if (!$user->authorise('core.edit.state', 'com_content.category.' . $catid))
			{
				$article->state = 0;
			}
		}

		// Check the data.
		if (!$article->check())
		{
			$obj->success = false;
			$obj->message = $article->getError();

			return $obj;
		}

		// Store the data.
		if (!$article->store())
		{
			$obj->success = false;
			$obj->message = $article->getError();

			return $obj;
		}

		$images = json_decode($article->images);

		foreach ($images as $key => $value)
		{
			if ($value)
			{
				$images->$key = Uri::base() . $value;
			}
		}

		$article->images = $images;
		$result = new stdClass;
		$result->results = $article;

		$obj->success = true;
		$obj->data = $result;

		return $obj;
	}

	/**
	 * Stop the request when the user may not edit the article
	 *
	 * @param   JUser    $user     User authenticated by com_api
	 * @param   JTable   $article  Article as it is stored now
	 * @param   integer  $catid    Requested category id
	 *
	 * @return  void
	 *
	 * @since  1.1
	 */
	private function checkEditAccess($user, $article, $catid)
	{
		$asset = 'com_content.article.' . $article->id;
		$isOwn = $user->id && $article->created_by == $user->id;

		if (!$user->authorise('core.edit', $asset) && !($isOwn && $user->authorise('core.edit.own', $asset)))
		{
			ApiError::raiseError(403, Text::_('JERROR_ALERTNOAUTHOR'));
		}

		// Moving an article to another category is the same as creating it there
		if ($catid != $article->catid)
		{
			$this->checkCreateAccess($user, $catid);
		}
	}

	/**
	 * Stop the request when the user may not create articles in the category
	 *
	 * @param   JUser    $user   User authenticated by com_api
	 * @param   integer  $catid  Category id
	 *
	 * @return  void
	 *
	 * @since  1.1
	 */
	private function checkCreateAccess($user, $catid)
	{
		$category = Table::getInstance('Category');

		if (!$category->load($catid) || $category->extension != 'com_content')
		{
			ApiError::raiseError(400, 'Invalid category id');
		}

		if (!$user->authorise('core.create', 'com_content.category.' . $catid))
		{
			ApiError::raiseError(403, Text::_('JERROR_ALERTNOAUTHOR'));
		}
	}
}
