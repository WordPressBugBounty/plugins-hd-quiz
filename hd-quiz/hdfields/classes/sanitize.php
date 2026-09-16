<?php

namespace hdquiz;

/* Sanitize data
-- Sanitizes field components, attributes, and values
------------------------------------------------------- */

class _hd_sanitize
{
	protected $data = array();
	protected $components = array();
	protected $fields = array();
	public $returnLabels = false;

	private $whole_value = array(
		"conditions"
	);

	public function __construct(array $data = array(), ?array $fields_list = null)
	{
		$this->data = $data;
		$this->getComponents();

		if (is_array($fields_list)) {
			$this->fields = $fields_list;
		} else {
			$fields = new _hd_fields();
			$this->fields = $fields->fields_list;
		}
	}

	private function getComponents(): void
	{
		$JSON = '{
	"id": "text_field",
	"type": "text_field",
	"heading_type": "text_field",
	"heading_content": "wp_kses",
	"label": "wp_kses",
	"tooltip": "wp_kses",
	"description": "wp_kses_post",
	"content": "wp_kses_post",
	"placeholder": "text_field",
	"required": "boolean",
	"prefix": "text_field",
	"postfix": "text_field",
	"attributes": "text_field",
	"options": "text_field",
	"media": "boolean",
	"column_type": "text_field",
	"action": "text_field",
	"default": "text_field",
	"hasParent": "boolean",
	"image": "text_field",
	"single": "boolean",
	"multiple": "boolean",
	"sortable": "boolean",
	"accepts": "text_field",
	"min": "text_field",
	"max": "text_field",
	"step": "text_field",
	"maxlength": "intval",
	"pattern": "text_field",
	"autocomplete": "text_field",
	"readonly": "boolean",
	"disabled": "boolean",
	"class": "text_field",
	"language": "text_field",
	"row_label": "text_field",
	"expanded": "boolean",
	"conditions": "conditions"
}';
		$components = json_decode($JSON, true);
		// allow field components to be filterable
		$components = apply_filters("hd_add_new_field_components", $components);
		if (!is_array($components)) {
			$components = array();
		}
		$this->components = $components;

		// NOTE: Attributes needs to be an array of objects
		// [{"name": "attribute name", "value":"attribute value"}]

		// NOTE: "single" is legacy. Nothing reads it, but it stays registered so
		// existing field definitions that declare it are not logged as unknown
	}

	public static function log(string $message): void
	{
		if (defined('WP_DEBUG') && WP_DEBUG) {
			error_log('HDFields: ' . $message);
		}
	}

	public function values(bool $flat = false, ?array $data = null): array
	{
		if (is_array($data)) {
			$this->data = $data;
		}

		$values = array();
		foreach ($this->data as $k => $field) {
			if (!is_array($field) || !isset($field["type"])) {
				self::log('no field type given for ' . $k);
				continue;
			}

			$type = $field["type"];
			if (!isset($this->fields[$type])) {
				self::log('no sanitization method found for field type ' . $type);
				continue;
			}

			$value = isset($field["value"]) ? $field["value"] : "";
			$method = isset($this->fields[$type]["value"]) ? $this->fields[$type]["value"] : "";

			if ($method !== "" && method_exists($this, $method)) {
				$v = $this->$method($value);
			} else {
				if ($method !== "" && function_exists($method)) {
					$v = $method($value);
				} else {
					// no method, no function, default to text
					$v = $this->text_field($value);
				}
			}

			if ($flat) {
				if ($this->returnLabels) {
					$values[$k] = array(
						"value" => $v,
						"label" => ""
					);
					if (isset($field["label"])) {
						$values[$k]["label"] = $this->wp_kses($field["label"]);
					}
				} else {
					$values[$k] = $v;
				}
			} else {
				$values[$k] = array(
					"value" => $v,
					"type"	=> $type
				);
			}
		}
		$this->data = $values;
		return $values;
	}

	public function fields(array $field_data): array
	{
		$data = array();
		foreach ($field_data as $k => $field) {
			if ($k === "children") {
				$data[$k] = $field; // will be sanitized once we get to child field
				continue;
			}
			if (!isset($this->components[$k])) {
				// drop it rather than pass an unsanitized (or bogus) value on to the renderer
				self::log('no component registered for field key ' . $k);
				continue;
			}
			$data[$k] = $this->component($k, $field);
		}
		return $data;
	}

	// NOTE: no type hints, a component value can be a scalar or an array
	private function component($k, $field)
	{
		$type = $this->components[$k];
		if (!method_exists($this, $type)) {
			self::log('no sanitization method "' . $type . '" for component ' . $k);
			return is_array($field) ? array() : "";
		}

		// some components are structured data, so the sanitizer has to see all of it
		if (in_array($type, $this->whole_value, true)) {
			return $this->$type($field);
		}

		if (!is_array($field)) {
			return $this->$type($field);
		}

		// assume an array of label|value pairs (or similar)
		$data = array();
		foreach ($field as $kk => $f) {
			if (is_array($f)) {
				$arr = array();
				foreach ($f as $kkk => $ff) {
					$arr[$kkk] = $this->$type($ff);
				}
				$data[$kk] = $arr;
			} else {
				// for things like default values as array
				$data[$kk] = $this->$type($f);
			}
		}
		return $data;
	}


	/* Sanitization functions
	------------------------------------------------------- */

	// anything that is not a usable scalar becomes an empty string
	private function to_string($value): string
	{
		if ($value === null || is_array($value) || is_object($value)) {
			return "";
		}
		return (string) $value;
	}

	/* Text
	-- NOTE: no stripslashes. Both entry points decode raw JSON out of
	-- wp_unslash($_POST[...]), so a value arriving here has already had the
	-- slashes WordPress added taken back off. Stripping again is a third pass
	-- over data that carries none, and it eats the backslashes somebody
	-- actually typed: a Windows path came out of it as C:Usersme
	-- NOTE: no type hints, this accepts and returns either a string or an array
	------------------------------------------------------- */
	public function text_field($value)
	{
		if (is_array($value)) {
			$data = array();
			foreach ($value as $k => $v) {
				$data[$k] = $this->text_field($v); // recurse, keys are kept
			}
			return $data;
		}
		return sanitize_text_field($this->to_string($value));
	}

	public function textarea_field($value): string
	{
		return sanitize_textarea_field($this->to_string($value));
	}

	// NOTE: this escapes on read as well as on save, so render_textarea_code
	// has to decode until stable before it escapes for output again
	public function textarea_code($value): string
	{
		return esc_html($this->to_string($value));
	}

	public function email_field($value): string
	{
		return sanitize_email($this->to_string($value));
	}

	public function url($value): string
	{
		return sanitize_url($this->to_string($value));
	}

	// NOTE: no type hints, this accepts and returns either a value or an array of values
	public function intval($value)
	{
		if (is_array($value)) {
			$data = array();
			foreach ($value as $k => $v) {
				$data[$k] = $this->intval($v);
			}
			return $data;
		}
		if ($value === "" || $value === null) {
			return "";
		}
		return intval($value);
	}

	// NOTE: no type hints, this accepts and returns either a value or an array of values
	public function floatval($value)
	{
		if (is_array($value)) {
			$data = array();
			foreach ($value as $k => $v) {
				$data[$k] = $this->floatval($v);
			}
			return $data;
		}
		if ($value === "" || $value === null) {
			return "";
		}
		return floatval($value);
	}

	// NOTE: no return type, an empty currency field stays an empty string
	public function currency($value)
	{
		if ($value === "" || $value === null || is_array($value)) {
			return "";
		}
		return floatval($value); // NOTE: number_format($value, 2) should be used when *visually* printing
	}

	/* Password
	-- Deliberately not run through sanitize_text_field, which strips characters
	-- that are perfectly legal in a password
	-- NOTE: HDFields stores what it is given and does not encrypt anything.
	-- Securing the value at rest is the host plugin's responsibility
	------------------------------------------------------- */
	public function password($value): string
	{
		return substr($this->to_string($value), 0, 255);
	}

	/* Repeater
	-- Rows are sanitized against their own child definitions by
	-- _hd_fields::sanitize_repeaters() before they ever reach this class,
	-- so all that is left to do is drop anything that is not a row
	------------------------------------------------------- */
	public function repeater($value): array
	{
		if (!is_array($value)) {
			return array();
		}
		$rows = array();
		foreach ($value as $row) {
			if (!is_array($row)) {
				continue;
			}
			array_push($rows, $row);
		}
		return $rows;
	}

	/* Conditions
	-- [{"field": "other_id", "operator": "==", "value": "yes"}]
	-- Rules that are not shaped correctly are dropped, so a typo hides nothing
	------------------------------------------------------- */
	public function conditions($value): array
	{
		if (!is_array($value)) {
			return array();
		}
		$allowed = array("==", "!=", ">", "<", ">=", "<=", "contains", "empty", "not_empty");
		$rules = array();
		foreach ($value as $rule) {
			if (!is_array($rule) || !isset($rule["field"]) || $rule["field"] === "") {
				self::log('condition rule is missing a field id');
				continue;
			}
			$operator = isset($rule["operator"]) ? $rule["operator"] : "==";
			if (!in_array($operator, $allowed, true)) {
				self::log('unknown condition operator ' . $this->to_string($operator));
				continue;
			}
			$clean = array(
				"field" => $this->text_field($rule["field"]),
				"operator" => $operator,
				"value" => ""
			);
			if (isset($rule["value"])) {
				$clean["value"] = $this->text_field($rule["value"]);
			}
			array_push($rules, $clean);
		}
		return $rules;
	}

	public function wp_kses_post($value): string
	{
		$value = wp_kses_post($this->to_string($value));
		// NOTE: the hd_content chain already runs wpautop, followed by
		// shortcode_unautop. Running wpautop again here would re-wrap the
		// shortcodes that shortcode_unautop just unwrapped
		$value = apply_filters('hd_content', $value);
		return $value;
	}

	public function wp_kses($value): string
	{
		$allowed_html = array(
			'a' =>  array(
				'id' => array(),
				'class' => array(),
				'href' => array(),
				'title' => array(),
				'target' => array()
			),
			'p' => array(),
			'span' => array(
				'id' => array(),
				'class' => array()
			),
			'strong' => array(),
			'em' => array(),
			'code' => array(),
			'sup' => array(),
			'sub' => array(),
			'small' =>  array(
				'id' => array(),
				'class' => array()
			),
			'br' => array()
		);

		/**
		 * Filters the HTML allowed in labels, tooltips and headings.
		 *
		 * @param array $allowed_html Tags and attributes in wp_kses() format.
		 */
		$allowed_html = apply_filters('hd_kses_allowed_html', $allowed_html);
		if (!is_array($allowed_html)) {
			$allowed_html = array();
		}
		return wp_kses($this->to_string($value), $allowed_html);
	}

	public function boolean($value): bool
	{
		return filter_var($value, FILTER_VALIDATE_BOOLEAN);
	}
}


/* Content filters
-- Custom filter to replace the_content filter and stop other plugins
-- from adding or modifying the content (looking at you social share plugins)
------------------------------------------------------- */
add_filter('hd_content', 'wptexturize');
add_filter('hd_content', 'convert_smilies');
add_filter('hd_content', 'convert_chars');
add_filter('hd_content', 'wpautop');
add_filter('hd_content', 'shortcode_unautop');
add_filter('hd_content', 'prepend_attachment');
