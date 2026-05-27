<?php

namespace PeterSav\Forms\Entity;

use XF\Mvc\Entity\Entity;
use XF\Mvc\Entity\Structure;

/**
 * COLUMNS
 * @property int|null $id
 * @property string $name
 * @property string $thread_title
 * @property string $above_form_html
 * @property int $destination
 * @property string $thread_button_text
 * @property bool $active
 * @property int $created_at
 * @property int $updated_at
 *
 * GETTERS
 * @property array $form_fields
 *
 * RELATIONS
 * @property \XF\Mvc\Entity\ArrayCollection<\PeterSav\Forms\Entity\FormField> $Fields
 */
class Form extends Entity {
	public function getRouteTitle() {
		return $this->name;
	}

	public function getFormFields(): array {
		$fields = [];
		$entityFields = $this->Fields;

		if (!$entityFields) {
			return $fields;
		}

		foreach ($entityFields as $field) {
			$options = [];

			foreach ($field->Options as $opt) {
				$options[$opt->option_value] = $opt->option_label;
			}

			$fields[$field->field_key] = [
					"type" => $field->field_type,
					"title" => $field->title,
					"description" => $field->description,
					"required" => $field->required,
					"auto_fill_php_callback" => $field->auto_fill_php_callback,
					"auto_fill_template_func" => $field->auto_fill_template_func,
					"options" => $options,
				] + ($field->field_config ?: []);
		}

		return $fields;
	}

	/**
	 * Deletes form's existing fields and definitions given an array of fields
	 * and a form id.
	 *
	 * - Deletes existing rows in `petersav_form_fields` and `petersav_form_field_options` for given form
	 * - Inserts new field rows in display-order increments of 10
	 * - Inserts option rows if provided in display-order increments of 10
	 *
	 * @param array<string, array<string, mixed>> $fieldsInput
	 * @throws \LogicException If called on unsaved form (form_id is null)
	 */
	public function syncFieldsFromArray(array $fieldsInput): void {
		$db = $this->db();
		$formId = $this->id;

		if (!$formId) {
			throw new \LogicException("Cannot sync fields for an unsaved form.");
		}

		// Remove existing fields and options
		$fieldIds = $db->fetchAllColumn(
			"SELECT field_id FROM petersav_form_fields WHERE form_id = ?",
			[$formId]
		);

		if ($fieldIds) {
			$db->delete("petersav_form_field_options", "field_id IN(" . $db->quote($fieldIds) . ")");
		}

		$db->delete("petersav_form_fields", "form_id = " . $db->quote($formId));

		$displayOrder = 10;

		// Loop through each field and insert into form fields and field options tables
		foreach ($fieldsInput as $fieldKey => $fieldDef) {
			if (!is_array($fieldDef)) {
				continue;
			}

			$fieldType = $fieldDef["type"] ?? "textfield";
			$title = $fieldDef["title"] ?? $fieldKey;
			$description = $fieldDef["description"] ?? "";
			$required = !empty($fieldDef["required"]);
			$autoFillPhp = $fieldDef["auto_fill_php_callback"] ?? "";
			$autoFillTemplate = $fieldDef["auto_fill_template_func"] ?? "";
			$options = (isset($fieldDef["options"]) && is_array($fieldDef["options"])) ? $fieldDef["options"] : [];

			$fieldConfig = $fieldDef;
			unset($fieldConfig["type"], $fieldConfig["title"], $fieldConfig["description"], $fieldConfig["required"], $fieldConfig["options"]);
			unset($fieldConfig["auto_fill_php_callback"], $fieldConfig["auto_fill_template_func"]);

			$db->insert("petersav_form_fields", [
				"form_id" => $formId,
				"field_key" => $fieldKey,
				"field_type" => $fieldType,
				"title" => $title,
				"description" => $description,
				"required" => $required ? 1 : 0,
				"auto_fill_php_callback" => $autoFillPhp,
				"auto_fill_template_func" => $autoFillTemplate,
				"display_order" => $displayOrder,
				"field_config" => json_encode($fieldConfig ?: []),
			]);
			$newFieldId = $db->lastInsertId();

			$optOrder = 10;
			foreach ($options as $optValue => $optLabel) {
				$db->insert("petersav_form_field_options", [
					"field_id" => $newFieldId,
					"option_value" => $optValue,
					"option_label" => $optLabel,
					"display_order" => $optOrder,
				]);

				$optOrder += 10;
			}

			$displayOrder += 10;
		}

		// When we unset XF will automatically fetch new relations from db
		// since we've changed the fields on entity
		unset($this->_relations["Fields"]);
		unset($this->_getterCache["form_fields"]);
	}

	public static function getStructure(Structure $structure) {
		$structure->table = "petersav_forms";
		$structure->shortName = "PeterSav\\Forms:Form";
		$structure->primaryKey = "id";
		$structure->columns = [
			"id" => ["type" => self::UINT, "autoIncrement" => true, "nullable" => true],
			"name" => ["type" => self::STR, "maxLength" => 100, "required" => true],
			"thread_title" => ["type" => self::STR, "maxLength" => 150, "required" => true],
			"above_form_html" => ["type" => self::STR, "default" => ""],
			"destination" => ["type" => self::UINT, "required" => true],
			"thread_button_text" => ["type" => self::STR, "maxLength" => 50, "required" => true],
			"active" => ["type" => self::BOOL, "default" => true],
			"created_at" => ["type" => self::UINT, "default" => \XF::$time],
			"updated_at" => ["type" => self::UINT, "default" => \XF::$time],
		];
		$structure->getters = ["form_fields" => true];
		$structure->relations = [
			"DestinationForum" => [
				"entity" => "XF:Forum",
				"type" => self::TO_ONE,
				"conditions" => [
					["node_id", "=", "\$destination"]
				],
				"primary" => true
			],
			"Fields" => [
				"entity" => "PeterSav\\Forms:FormField",
				"type" => self::TO_MANY,
				"conditions" => [["form_id", "=", "\$id"]],
				"order" => ["display_order", "ASC"],
			],
		];

		return $structure;
	}
}
