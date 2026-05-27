<?php

namespace PeterSav\Forms\Pub\Controller;

use PeterSav\Forms\Entity\Form;
use XF\Pub\Controller\AbstractController;
use XF\Mvc\ParameterBag;

class Index extends AbstractController
{
  /**
   * Send to forum landing if theres no form id
   *
   * @param ParameterBag $params
   * @return \XF\Mvc\Reply\AbstractReply
   */
  public function actionIndex(ParameterBag $params)
  {
    if (!$params["id"]) {
      return $this->redirect($this->buildLink("index"));
    }

    $form = $this->assertFormExists($params["id"]);
    return $this->redirectPermanent($this->buildLink("forms/fill", $form));
  }

  /**
   * Build view template form form fields and prefill fields
   * that have auto fill callbacks with PHP or XF template functions
   *
   * @param ParameterBag $params
   * @return \XF\Mvc\Reply\AbstractReply
   */
  public function actionFill(ParameterBag $params)
  {
    $user = \XF::visitor();

    if (!$user->user_id) {
      // Can't fill a form if you aren't logged in...
      throw $this->exception($this->noPermission());
    }

    $form = $this->assertFormExists($params["id"]);
    $this->assertCanonicalUrl($this->buildLink("forms/fill", $form));

    $fieldValues = [];
    foreach ($form->form_fields as $fieldId => $field) {
      $value = "";

      if (!empty($field["auto_fill_php_callback"])) {
        if (is_callable($field["auto_fill_php_callback"])) {
          $value = call_user_func($field["auto_fill_php_callback"], $field, $form, $user);
        }
      } elseif (!empty($field["auto_fill_template_func"])) {
        try {
          $templater = $this->app()->templater();
          $expression = trim($field["auto_fill_template_func"]);

          // Evaluate like XenForo template expressions
          $compiler = $this->app()->templateCompiler();
          $compiler->reset();

          $ast = $compiler->compileToAst("{{ " . $expression . " }}");
          $phpExpression = $compiler->compileInlineList($ast->children, ["escape" => false]);

          $__vars = [
            "xf" => $this->app()->getGlobalTemplateData(),
            "user" => $user
          ];

          $evaluator = eval("return function(\$__templater, array \$__vars) { return " . $phpExpression . "; };");
          $result = $evaluator($templater, $__vars);

          if (is_bool($result)) {
            $value = $result ? "1" : "";
          } elseif (is_scalar($result)) {
            $value = (string)$result;
          } elseif (is_object($result) && method_exists($result, "__toString")) {
            $value = (string)$result;
          } else {
            $value = "";
          }
        } catch (\Throwable $e) {
          $value = "";
        }
      }
      $fieldValues[$fieldId] = $value;
    }

    $viewParams = [
      "form" => $form,
      "fieldValues" => $fieldValues
    ];

    return $this->view("", "petersav_forms_fill", $viewParams);
  }

  public function actionSubmit(ParameterBag $params)
  {
    $this->assertPostOnly();
    $user = \XF::visitor();
    $form_id = $this->filter("form_id", "int");

    if (!$user->user_id) {
      throw $this->exception($this->noPermission());
    }

    if (!$form_id) {
      return $this->error("You have selected an invalid form to submit!");
    }

    $form = $this->assertFormExists($form_id);
    $responses = $this->filter(["response" => "array"]);

    $fields = $form->form_fields;
    $threadTitle = $form->thread_title;
    $threadContent = "";
    $errors = "";

    $threadTitle = str_replace("{\$username}", $user->username, $threadTitle);

    // BEGIN CONTENT CHECKING
    foreach ($responses["response"] as $key => $response) {
      $key = str_replace("_html", "", $key); // Fix for key indexing since WYSIWYG uses _html

      if (isset($fields[$key]) && $fields[$key]["required"] == true) {
        if (!isset($response) or $response == "" or is_null($response)) {
          $errors .= "You must fill in '" . $fields[$key]["title"] . "'<br>";
        }

        if ($fields[$key]["type"] == "combobox" and $response == "unselected") {
          $errors .= "You must select an option for '" . $fields[$key]["title"] . "'<br>";
        }
      }
    }

    if ($errors) return $this->error($errors);

    // BEGIN THREAD FORMATTING
    foreach ($responses["response"] as $key => $response) {
      $key = str_replace("_html", "", $key); // Fix for key indexing since WYSIWYG uses _html

      if (!isset($fields[$key])) continue;

      if (strpos($threadTitle, "{\$response_" . $key . "}")) {
        if ($fields[$key]["type"] == "combobox") {
          $threadTitle = str_replace("{\$response_" . $key . "}", $fields[$key]["options"][$response], $threadTitle);
        } else {
          $threadTitle = str_replace("{\$response_" . $key . "}", $response, $threadTitle);
        }
      }

      if ($fields[$key]["type"] == "textfield") { // WYSIWYF is different (response_{$id}_html) so filter textfield
        $threadContent .= "[B]" . $fields[$key]["title"] . "[/B]";
        $threadContent .= "[INDENT]" . $response . "[/INDENT]";
      } elseif ($fields[$key]["type"] == "WYSIWYG") {
        $threadContent .= "[B]" . $fields[$key]["title"] . "[/B]";
        $threadContent .= "[INDENT]" . \XF\Html\Renderer\BbCode::renderFromHtml($response) . "[/INDENT]";
      } elseif ($fields[$key]["type"] == "combobox") {
        $threadContent .= "[B]" . $fields[$key]["title"] . "[/B]";
        $threadContent .= "[INDENT]" . $fields[$key]["options"][$response] . "[/INDENT]";
      }
    }

    // BEGIN THREAD CREATION
    $forum = $this->finder("XF:Forum")->with("Node", true)->where("node_id", $form->destination)->fetchOne();

    /** @var \XF\Service\Thread\CreatorService $creator */
    $creator = \XF::service("XF:Thread\\CreatorService", $forum);
    $creator->setContent($threadTitle, $threadContent, false);
    $creator->setPrefix($forum->default_prefix_id);
    $creator->setIsAutomated();

    $thread = $creator->save();
    $creator->sendNotifications();

    return $this->redirect($this->buildLink("threads", $thread), "Your form has been submitted!");
  }

  /**
   * @param int $id
   * @param array $with
   * @param null|string $phraseKey
   *
   * @return \PeterSav\|\XF\Mvc\Entity\Entity
   * @throws \XF\Mvc\Reply\Exception
   */
  protected function assertFormExists($id, array $with = [], $phraseKey = null)
  {
    return $this->assertRecordExists("PeterSav\\Forms:Form", $id, $with, $phraseKey);
  }
}
