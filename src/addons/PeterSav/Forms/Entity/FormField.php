<?php

namespace PeterSav\Forms\Entity;

use XF\Mvc\Entity\Entity;
use XF\Mvc\Entity\Structure;

/**
 * COLUMNS
 * @property int|null $field_id
 * @property int $form_id
 * @property string $field_key
 * @property string $field_type
 * @property string $title
 * @property string $description
 * @property bool $required
 * @property string $auto_fill_php_callback
 * @property string $auto_fill_template_func
 * @property int $display_order
 * @property array $field_config
 *
 * RELATIONS
 * @property \XF\Mvc\Entity\ArrayCollection<\PeterSav\Forms\Entity\FormFieldOption> $Options
 */
class FormField extends Entity {
	public static function getStructure(Structure $structure) {
		$structure->table = "petersav_form_fields";
		$structure->shortName = "PeterSav\\Forms:FormField";
		$structure->primaryKey = "field_id";
		$structure->columns = [
			"field_id" => ["type" => self::UINT, "autoIncrement" => true, "nullable" => true],
			"form_id" => ["type" => self::UINT, "required" => true],
			"field_key" => ["type" => self::STR, "maxLength" => 50, "required" => true],
			"field_type" => ["type" => self::STR, "maxLength" => 25, "required" => true],
			"title" => ["type" => self::STR, "maxLength" => 255, "required" => true],
			"description" => ["type" => self::STR, "default" => ""],
			"required" => ["type" => self::BOOL, "default" => false],
			"auto_fill_php_callback" => ["type" => self::STR, "maxLength" => 200, "default" => ""],
			"auto_fill_template_func" => ["type" => self::STR, "maxLength" => 100, "default" => ""],
			"display_order" => ["type" => self::UINT, "default" => 10],
			"field_config" => ["type" => self::JSON_ARRAY, "default" => []],
		];
		$structure->getters = [];
		$structure->relations = [
			"Form" => [
				"entity" => "PeterSav\\Forms:Form",
				"type" => self::TO_ONE,
				"conditions" => [["id", "=", "\$form_id"]],
				"primary" => true,
			],
			"Options" => [
				"entity" => "PeterSav\\Forms:FormFieldOption",
				"type" => self::TO_MANY,
				"conditions" => "field_id",
				"order" => ["display_order", "ASC"],
			],
		];

		return $structure;
	}
}
