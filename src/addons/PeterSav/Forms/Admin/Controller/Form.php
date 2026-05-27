<?php

namespace PeterSav\Forms\Admin\Controller;

use PeterSav\Forms\Entity\Form as FormEntity;
use XF\Admin\Controller\AbstractController;
use XF\Mvc\ParameterBag;
use XF\Repository\NodeRepository;

class Form extends AbstractController
{
  protected function preDispatchController($action, ParameterBag $params)
  {
    $this->assertAdminPermission("manage_forms_and_apps");
  }

  public function actionIndex()
  {
    $forms = $this->finder("PeterSav\\Forms:Form")->fetch();

    $viewParams = [
      "forms" => $forms
    ];

    return $this->view("PeterSav\\Forms:Form\\List", "petersav_forms_list", $viewParams);
  }

  public function formAddEdit(FormEntity $form)
  {
    $nodeRepo = $this->repository(NodeRepository::class);
    $nodeList = $nodeRepo->getFullNodeList();
    $nodeRepo->loadNodeTypeDataForNodes($nodeList);
    $nodeTree = $nodeRepo->createNodeTree($nodeList);

    $viewParams = [
      "form" => $form,
      "nodeTree" => $nodeTree,
    ];

    return $this->view("PeterSav\\Forms:Form\\Edit", "petersav_forms_edit", $viewParams);
  }

  public function actionEdit(ParameterBag $params)
  {
    $form = $this->assertFormExists($params->id);

    return $this->formAddEdit($form);
  }

  public function actionAdd()
  {
    $form = $this->em()->create("PeterSav\\Forms:Form");

    return $this->formAddEdit($form);
  }

  protected function formSaveProcess(FormEntity $form)
  {
    $formAction = $this->formAction();

    $formInput = $this->filter([
      "name" => "str",
      "thread_title" => "str",
      "above_form_html" => "str",
      "destination" => "uint",
      "thread_button_text" => "str",
      "active" => "bool",
    ]);

    $fieldsInput = $this->filter("fields", "array");
    $fieldsArray = [];
    foreach ($fieldsInput as $fieldDef) {
      if (!is_array($fieldDef)) {
        continue;
      }

      $fieldKey = trim($fieldDef["field_key"] ?? "");
      if ($fieldKey === "") {
        continue;
      }

      $fieldType = $fieldDef["type"] ?? "textfield";
      $title = trim($fieldDef["title"] ?? $fieldKey);
      $description = $fieldDef["description"] ?? "";
      $required = !empty($fieldDef["required"]);
      $autoFillPhp = trim($fieldDef["auto_fill_php_callback"] ?? "");
      $autoFillTemplate = trim($fieldDef["auto_fill_template_func"] ?? "");

      $options = [];
      if ($fieldType === "combobox" && !empty($fieldDef["options"]) && is_array($fieldDef["options"])) {
        foreach ($fieldDef["options"] as $opt) {
          if (!is_array($opt)) {
            continue;
          }

          $optValue = trim($opt["value"] ?? "");
          $optLabel = trim($opt["label"] ?? "");

          if ($optValue === "" && $optLabel === "") {
            continue;
          }

          if ($optValue === "") {
            $optValue = $optLabel;
          }
          if ($optLabel === "") {
            $optLabel = $optValue;
          }

          $options[$optValue] = $optLabel;
        }
      }

      $fieldsArray[$fieldKey] = [
        "type" => $fieldType,
        "title" => $title,
        "description" => $description,
        "required" => $required,
        "auto_fill_php_callback" => $autoFillPhp,
        "auto_fill_template_func" => $autoFillTemplate,
        "options" => $options,
      ];
    }

    $formAction->basicEntitySave($form, $formInput);
    $formAction->apply(function () use ($form, $fieldsArray) {
      $form->updated_at = \XF::$time;

      if ($form->created_at <= 0) {
        $form->created_at = \XF::$time;
      }

      $form->save(false, false);
      $form->syncFieldsFromArray($fieldsArray);
    });

    return $formAction;
  }

  public function actionSave(ParameterBag $params)
  {
    $this->assertPostOnly();

    if ($params->id) {
      $form = $this->assertFormExists($params->id);
    } else {
      $form = $this->em()->create("PeterSav\\Forms:Form");
    }

    $this->formSaveProcess($form)->run();

    return $this->redirect($this->buildLink("forms"));
  }

  public function actionSortFields(ParameterBag $params)
  {
    $form = $this->assertFormExists($params->id);

    if ($this->isPost()) {
      $raw = (string)$this->filter("fields", "str");
      $data = @json_decode($raw, true);

      if (!is_array($data)) {
        $data = [];
      }

      // Determine list order for fields based on lft
      $items = [];
      foreach ($data as $row) {
        if (!is_array($row)) {
          continue;
        }

        $fieldId = isset($row["id"]) ? $row["id"] : 0;
        $lft = isset($row["lft"]) ? $row["lft"] : 0;

        if ($fieldId <= 0 || $lft <= 0) {
          continue;
        }

        $items[$fieldId] = $lft;
      }

      asort($items, SORT_NUMERIC);
      $fieldIds = array_keys($items);

      if ($fieldIds) {
        $db = $this->app()->db();
        $formId = $form->id;

        $validIds = $db->fetchAllColumn(
          "SELECT field_id FROM petersav_form_fields WHERE form_id = ?",
          [$formId]
        );
        $validLookup = array_fill_keys(array_map("intval", $validIds), true);

        $displayOrder = 10;
        foreach ($fieldIds as $fieldId) {
          if (!isset($validLookup[$fieldId])) {
            continue;
          }

          $db->update(
            "petersav_form_fields",
            ["display_order" => $displayOrder],
            "field_id = " . $db->quote($fieldId) . " AND form_id = " . $db->quote($formId)
          );

          $displayOrder += 10;
        }
      }

      return $this->redirect($this->buildLink("forms/edit", $form));
    }

    $viewParams = [
      "form" => $form,
    ];

    return $this->view("PeterSav\\Forms:Form\\SortFields", "petersav_forms_sort_fields", $viewParams);
  }

  public function actionDelete(ParameterBag $params)
  {
    $form = $this->assertFormExists($params->id);

    /** @var \XF\ControllerPlugin\DeletePlugin $plugin */
    $plugin = $this->plugin("XF:Delete");

    return $plugin->actionDelete(
      $form,
      $this->buildLink("forms/delete", $form),
      $this->buildLink("forms/edit", $form),
      $this->buildLink("forms"),
      $form->name
    );
  }

  /**
   * @param int $id
   * @param array $with
   * @param null|string $phraseKey
   *
   * @return FormEntity
   * @throws \XF\Mvc\Reply\Exception
   */
  protected function assertFormExists($id, array $with = [], $phraseKey = null)
  {
    return $this->assertRecordExists("PeterSav\\Forms:Form", $id, $with, $phraseKey);
  }
}
