<?php

namespace PeterSav\Forms;

use XF\AddOn\AbstractSetup;
use XF\AddOn\StepRunnerInstallTrait;
use XF\AddOn\StepRunnerUninstallTrait;
use XF\AddOn\StepRunnerUpgradeTrait;

use XF\Db\Schema\Create;
use XF\Db\Schema\Alter;

class Setup extends AbstractSetup
{
  use StepRunnerInstallTrait;
  use StepRunnerUpgradeTrait;
  use StepRunnerUninstallTrait;

  /*
	 * Create DB tables for forms, fields, and field options
	 */
  public function installStep1()
  {
    $sm = $this->schemaManager();

    $sm->createTable("petersav_forms", function (Create $table) {
      $table->addColumn("id", "int")->autoIncrement();
      $table->addColumn("name", "varchar", 100);
      $table->addColumn("thread_title", "varchar", 150);
      $table->addColumn("above_form_html", "mediumtext");
      $table->addColumn("destination", "int")->setDefault(0);
      $table->addColumn("thread_button_text", "varchar", 50);
      $table->addColumn("active", "tinyint")->setDefault(1);
      $table->addColumn("created_at", "int")->setDefault(\XF::$time);
      $table->addColumn("updated_at", "int")->setDefault(\XF::$time);
      $table->addPrimaryKey("id");
    });

    $sm->createTable("petersav_form_fields", function (Create $table) {
      $table->addColumn("field_id", "int")->autoIncrement();
      $table->addColumn("form_id", "int");
      $table->addColumn("field_key", "varchar", 50);
      $table->addColumn("field_type", "varchar", 25);
      $table->addColumn("title", "varchar", 255);
      $table->addColumn("description", "mediumtext");
      $table->addColumn("required", "tinyint")->setDefault(0);
      $table->addColumn("auto_fill_php_callback", "varchar", 200)->setDefault("");
      $table->addColumn("auto_fill_template_func", "varchar", 100)->setDefault("");
      $table->addColumn("display_order", "int")->setDefault(10);
      $table->addColumn("field_config", "json");
      $table->addPrimaryKey("field_id");
      $table->addUniqueKey(["form_id", "field_key"], "form_field_key");
      $table->addKey(["form_id", "display_order"], "form_order");
    });

    $sm->createTable("petersav_form_field_options", function (Create $table) {
      $table->addColumn("option_id", "int")->autoIncrement();
      $table->addColumn("field_id", "int");
      $table->addColumn("option_value", "varchar", 100);
      $table->addColumn("option_label", "varchar", 100);
      $table->addColumn("display_order", "int")->setDefault(10);
      $table->addPrimaryKey("option_id");
      $table->addUniqueKey(["field_id", "option_value"], "field_value");
      $table->addKey(["field_id", "display_order"], "field_order");
    });
  }

  public function upgrade1000100Step1()
  {
    $sm = $this->schemaManager();

    // Create new tables if they don't exist yet
    if (!$sm->tableExists("petersav_form_fields")) {
      $sm->createTable("petersav_form_fields", function (Create $table) {
        $table->addColumn("field_id", "int")->autoIncrement();
        $table->addColumn("form_id", "int");
        $table->addColumn("field_key", "varchar", 50);
        $table->addColumn("field_type", "varchar", 25);
        $table->addColumn("title", "varchar", 100);
        $table->addColumn("description", "mediumtext");
        $table->addColumn("required", "tinyint")->setDefault(0);
        $table->addColumn("auto_fill_php_callback", "varchar", 200)->setDefault("");
        $table->addColumn("auto_fill_template_func", "varchar", 100)->setDefault("");
        $table->addColumn("display_order", "int")->setDefault(10);
        $table->addColumn("field_config", "json");
        $table->addPrimaryKey("field_id");
        $table->addUniqueKey(["form_id", "field_key"], "form_field_key");
        $table->addKey(["form_id", "display_order"], "form_order");
      });
    }

    if (!$sm->tableExists("petersav_form_field_options")) {
      $sm->createTable("petersav_form_field_options", function (Create $table) {
        $table->addColumn("option_id", "int")->autoIncrement();
        $table->addColumn("field_id", "int");
        $table->addColumn("option_value", "varchar", 100);
        $table->addColumn("option_label", "varchar", 100);
        $table->addColumn("display_order", "int")->setDefault(10);
        $table->addPrimaryKey("option_id");
        $table->addUniqueKey(["field_id", "option_value"], "field_value");
        $table->addKey(["field_id", "display_order"], "field_order");
      });
    }

    // Migrate legacy JSON fields into new normalized tables
    $columns = $this->db()->getSchemaManager()->getTableColumnDefinitions("petersav_forms");
    $hasLegacyJson = isset($columns["form_fields"]);
    if ($hasLegacyJson) {
      $rows = $this->db()->fetchAll("SELECT * FROM petersav_forms");
      foreach ($rows as $row) {
        $formId = (int)$row["id"];
        $rawJson = $row["form_fields"] ?? null;
        if (!$rawJson) {
          continue;
        }

        $fields = json_decode($rawJson, true);
        if (!is_array($fields)) {
          continue;
        }

        $displayOrder = 10;
        foreach ($fields as $fieldKey => $fieldDef) {
          if (!is_array($fieldDef)) {
            continue;
          }

          $fieldKey = (string)$fieldKey;
          $fieldType = (string)($fieldDef["type"] ?? "textfield");
          $title = (string)($fieldDef["title"] ?? $fieldKey);
          $description = (string)($fieldDef["description"] ?? "");
          $required = !empty($fieldDef["required"]);

          $this->db()->insert("petersav_form_fields", [
            "form_id" => $formId,
            "field_key" => $fieldKey,
            "field_type" => $fieldType,
            "title" => $title,
            "description" => $description,
            "required" => $required ? 1 : 0,
            "display_order" => $displayOrder,
            "field_config" => json_encode([]),
          ]);
          $newFieldId = (int)$this->db()->lastInsertId();

          $options = (isset($fieldDef["options"]) && is_array($fieldDef["options"])) ? $fieldDef["options"] : [];
          $optOrder = 10;
          foreach ($options as $optValue => $optLabel) {
            $this->db()->insert("petersav_form_field_options", [
              "field_id" => $newFieldId,
              "option_value" => (string)$optValue,
              "option_label" => (string)$optLabel,
              "display_order" => $optOrder,
            ]);
            $optOrder += 10;
          }

          $displayOrder += 10;
        }
      }
    }

    // Update forms table schema
    $sm->alterTable("petersav_forms", function (Alter $table) use ($hasLegacyJson) {
      $table->changeColumn("name", "varchar", 100);
      $table->changeColumn("thread_title", "varchar", 150);
      $table->changeColumn("above_form_html", "mediumtext");

      if (!$table->getColumnDefinition("active")) {
        $table->addColumn("active", "tinyint")->setDefault(1);
      }

      if (!$table->getColumnDefinition("created_at")) {
        $table->addColumn("created_at", "int")->setDefault(\XF::$time);
      }

      if (!$table->getColumnDefinition("updated_at")) {
        $table->addColumn("updated_at", "int")->setDefault(\XF::$time);
      }

      if ($hasLegacyJson && $table->getColumnDefinition("form_fields")) {
        $table->dropColumns(["form_fields"]);
      }
    });

    // Ensure timestamps exist for existing forms
    if (!$hasLegacyJson) {
      // no-op
    } else {
      $this->db()->query(
        "UPDATE petersav_forms SET created_at = IF(created_at = 0 OR created_at IS NULL, ?, created_at), updated_at = IF(updated_at = 0 OR updated_at IS NULL, ?, updated_at)",
        [\XF::$time, \XF::$time]
      );
    }

    $sm->alterTable("petersav_form_fields", function (Alter $table) {
      if (!$table->getColumnDefinition("auto_fill_php_callback")) {
        $table->addColumn("auto_fill_php_callback", "varchar", 200)->setDefault("")->after("required");
      }

      if (!$table->getColumnDefinition("auto_fill_template_func")) {
        $table->addColumn("auto_fill_template_func", "varchar", 100)->setDefault("")->after("auto_fill_php_callback");
      }
    });

    $fields = $this->db()->fetchAll("SELECT field_id, field_config FROM petersav_form_fields");
    foreach ($fields as $field) {
      $config = json_decode($field["field_config"], true);

      if (is_array($config) && (isset($config["auto_fill_php_callback"]) || isset($config["auto_fill_template_func"]))) {
        $php = $config["auto_fill_php_callback"] ?? "";
        $tpl = $config["auto_fill_template_func"] ?? "";

        unset($config["auto_fill_php_callback"], $config["auto_fill_template_func"]);

        $this->db()->update("petersav_form_fields", [
          "auto_fill_php_callback" => $php,
          "auto_fill_template_func" => $tpl,
          "field_config" => json_encode($config)
        ], "field_id = ?", $field["field_id"]);
      }
    }
  }

  public function upgrade1000200Step1()
  {
    $sm = $this->schemaManager();

    $sm->alterTable("petersav_form_fields", function (Alter $table) {
      $table->changeColumn("title", "varchar", 255);
    });
  }
}
