<?php

namespace PeterSav\Forms\XF\Pub\Controller;

use XF\Mvc\ParameterBag;

/**
 * Prevent users from directly accessing thread creation page by entering the node/forum section id
 * directly into thread creation URL. Instead, redirect to form fill page if the node/forum
 * section id is associated with with a form/application.
 */
class ForumController extends XFCP_ForumController {
	public function actionPostThread(ParameterBag $params) {
		if ($params->node_id || $params->node_name) {
			$forum = $this->assertViewableForum($params->node_id ?: $params->node_name);

			$form = $this->finder("PeterSav\\Forms:Form")
				->where("active", 1)
				->where("destination", $forum->node_id)
				->order("id")
				->fetchOne();

			if ($form) {
				return $this->redirect($this->buildLink("forms/fill", $form));
			}
		}

		return parent::actionPostThread($params);
	}
}
