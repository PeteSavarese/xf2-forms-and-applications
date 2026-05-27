<?php

namespace PeterSav\Forms\Entity;

use XF\Mvc\Entity\Entity;
use XF\Mvc\Entity\Structure;

/**
 * COLUMNS
 * @property int|null $option_id
 * @property int $field_id
 * @property string $option_value
 * @property string $option_label
 * @property int $display_order
 */
class FormFieldOption extends Entity {
	public static function getStructure(Structure $structure) {
		$structure->table = "petersav_form_field_options";
		$structure->shortName = "PeterSav\\Forms:FormFieldOption";
		$structure->primaryKey = "option_id";
		$structure->columns = [
			"option_id" => ["type" => self::UINT, "autoIncrement" => true, "nullable" => true],
			"field_id" => ["type" => self::UINT, "required" => true],
			"option_value" => ["type" => self::STR, "maxLength" => 100, "required" => true],
			"option_label" => ["type" => self::STR, "maxLength" => 100, "required" => true],
			"display_order" => ["type" => self::UINT, "default" => 10],
		];
		$structure->getters = [];
		$structure->relations = [
			"Field" => [
				"entity" => "PeterSav\\Forms:FormField",
				"type" => self::TO_ONE,
				"conditions" => "field_id",
				"primary" => true,
			],
		];

		return $structure;
	}
}
