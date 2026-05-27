<?php

namespace PeterSav\Forms;

class Helpers {
	public static function getNodeCreateButton($node_id) {
		$app = \XF::app();
		$form = $app->finder("PeterSav\\Forms:Form")
			->where("destination", (int)$node_id)
			->where("active", 1)
			->fetchOne();

		if ($form) {
			$link = $app->router("public")->buildLink("forms/fill", $form);
			return "
        <a href=\"{$link}\" class=\"button--cta button button--icon button--icon--write\">
          <span class=\"button-text\">" . \XF::escapeString($form->thread_button_text) . "</span>
        </a>";
		}

		$forum = $app->find("XF:Forum", (int)$node_id);
		if (!$forum) {
			return "";
		}

		$link = $app->router("public")->buildLink("forums/post-thread", $forum);
		$phrase = $forum->TypeHandler->getTypeActionPhrase("cta") ?: \XF::phrase("post_thread");

		return "
      <a href=\"{$link}\" class=\"button button--icon button--icon--write button--cta\" rel=\"nofollow\">
      <span class=\"button-text\">{$phrase}</span></a>
    ";
	}
}
