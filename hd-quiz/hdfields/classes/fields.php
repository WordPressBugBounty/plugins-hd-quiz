<?php

namespace hdquiz;

/* Fields
-- Gets, saves, and displays data
------------------------------------------------------- */

class _hd_fields
{
    const VERSION = "0.5.1";
    const NULL_VALUE = "hd_null";
    const SHARED_COMPONENTS = array("class", "conditions");

    public $tabs = ""; // if data is contained in tabs. Accepts: "", "vertical", or "horizontal"
    public $fields_list = array(); // stores field type, value sanitization type, and field components
    public $fields = array(); // stores field data for display
    public $field_values = array(); // stores field value data
    public $values = array(); // stores flat array of cleaned values
    public $media = false; // if we need to enqueue media libraries (for WP Admin editor or media upload)
    public $code = false; // if any field asked for the bundled CodeMirror
    public $returnLabels = false; // if we should return label, value pair
    private $html = ""; // rendered HTML to return
    private $sanitizer = null; // built once, it holds no per field state
    private $value_overlay = array(); // repeater rows supply their own values, keyed by namespaced child id
    private static $file = ""; // this copy's HDFields.php, what the asset urls resolve against

    public static function handle(): string
    {
        return 'hdfields_' . __NAMESPACE__;
    }

    public static function init(string $file): void
    {
        if (self::$file !== "") {
            return;
        }
        self::$file = $file;

        add_action('init', array(__CLASS__, 'load_textdomain'));
        add_action('admin_enqueue_scripts', array(__CLASS__, 'register_assets'));
        add_action('wp_enqueue_scripts', array(__CLASS__, 'register_assets'));
    }

    public static function load_textdomain(): void
    {
        if (self::$file === "") {
            return;
        }
        load_plugin_textdomain('hdfields', false, dirname(plugin_basename(self::$file)) . '/languages');
    }

    public static function register_assets(): void
    {
        if (self::$file === "") {
            return;
        }
        $url = plugin_dir_url(self::$file);
        $handle = self::handle();

        wp_register_style($handle, $url . 'style.css', array(), self::VERSION);
        wp_register_script($handle, $url . 'script.js', array(), self::VERSION, true);

        // NOTE: the object name stays global, script.js reads _hd_l10n by name
        wp_localize_script($handle, '_hd_l10n', array(
            'ajaxurl' => admin_url('admin-ajax.php'),
            // NOTE: %d is replaced in script.js, so it stays in the translated string
            'enterCharacters' => __('Enter %d or more characters', 'hdfields'),
            'noResults' => __('No results found', 'hdfields'),
            'invalidEmail' => __('Enter a valid email address', 'hdfields'),
            'invalidWebsite' => __('Enter a valid URL', 'hdfields'),
            'showPassword' => __('Show password', 'hdfields'),
            'hidePassword' => __('Hide password', 'hdfields'),
            'uploadImage' => __('upload image', 'hdfields'),
            'galleryImage' => __('click to delete, drag and drop to reorder', 'hdfields'),
            /* translators: %d: position of the row in the list */
            'repeaterRow' => __('Row %d', 'hdfields'),
            'metaInvalid' => __('Some fields were not saved. Check the highlighted fields below the editor.', 'hdfields'),
            // shown on the save button itself for a moment after a save lands
            'saved' => __('Saved', 'hdfields'),
            // the response body was not JSON, usually a PHP error printed ahead of it
            'badResponse' => __('The server returned an unexpected response. Check the browser console and your PHP error log.', 'hdfields')
        ));
    }

    public static function enqueue(): void
    {
        if (self::$file === "") {
            _hd_sanitize::log('enqueue() was called before init(), include HDFields.php rather than the class files');
            return;
        }
        
        foreach (wp_scripts()->queue as $queued) {
            if ($queued !== self::handle() && strpos($queued, 'hdfields') === 0) {
                _hd_sanitize::log('another HDFields copy (' . $queued . ') is already on this page, skipping ' . self::handle());
                return;
            }
        }

        if (!wp_style_is(self::handle(), 'registered')) {
            self::register_assets();
        }

        wp_enqueue_style(self::handle());
        wp_enqueue_script(self::handle());
    }


    // NOTE: $tabs is not type hinted, older callers pass false for "no tabs"
    public function __construct(?array $fields = array(), ?array $values = array(), $tabs = "")
    {
        $this->tabs = sanitize_text_field(is_string($tabs) ? $tabs : "");
        $this->fields = is_array($fields) ? $fields : array();
        $this->field_values = is_array($values) ? $values : array();
        $this->getFields();
    }

    private function getFields(): void
    {
        $JSON = '{
            "heading": { "value": "wp_kses", "components": ["heading_type", "heading_content"] },
            "text": { "value": "text_field", "components": ["label", "required", "tooltip", "description", "placeholder", "prefix", "postfix", "attributes", "maxlength", "pattern", "autocomplete", "readonly", "disabled"] },
            "textarea": { "value": "textarea_field", "components": ["label", "required", "tooltip", "description", "placeholder", "prefix", "postfix", "attributes", "maxlength", "readonly", "disabled"] },
            "textarea_code": { "value": "textarea_code", "components": ["label", "required", "tooltip", "description", "placeholder", "prefix", "postfix", "attributes", "maxlength", "language", "readonly", "disabled"] },
            "email": { "value": "email_field", "components": ["label", "required", "tooltip", "description", "placeholder", "prefix", "postfix", "attributes", "maxlength", "pattern", "autocomplete", "readonly", "disabled"] },
            "website": { "value": "url", "components": ["label", "required", "tooltip", "description", "placeholder", "prefix", "postfix", "attributes", "maxlength", "pattern", "autocomplete", "readonly", "disabled"] },
            "tel": { "value": "text_field", "components": ["label", "required", "tooltip", "description", "placeholder", "prefix", "postfix", "attributes", "maxlength", "pattern", "autocomplete", "readonly", "disabled"] },
            "password": { "value": "password", "components": ["label", "required", "tooltip", "description", "placeholder", "prefix", "postfix", "attributes", "maxlength", "pattern", "autocomplete", "readonly", "disabled"] },
            "integer": { "value": "intval", "components": ["label", "required", "tooltip", "description", "placeholder", "prefix", "postfix", "attributes", "min", "max", "step", "readonly", "disabled"] },
            "float": { "value": "floatval", "components": ["label", "required", "tooltip", "description", "placeholder", "prefix", "postfix", "attributes", "min", "max", "step", "readonly", "disabled"] },
            "currency": { "value": "currency", "components": ["label", "required", "tooltip", "description", "placeholder", "prefix", "postfix", "attributes", "min", "max", "step", "readonly", "disabled"] },
            "range": { "value": "floatval", "components": ["label", "required", "tooltip", "description", "prefix", "postfix", "attributes", "min", "max", "step", "readonly", "disabled"] },
            "content": { "value": "wp_kses_post", "components": ["content"] },
            "divider": { "value": "", "components": ["label"] },
            "date": { "value": "text_field", "components": ["label", "required", "tooltip", "description", "prefix", "postfix", "attributes", "min", "max", "readonly", "disabled"] },
            "time": { "value": "text_field", "components": ["label", "required", "tooltip", "description", "prefix", "postfix", "attributes", "min", "max", "step", "readonly", "disabled"] },
            "datetime": { "value": "text_field", "components": ["label", "required", "tooltip", "description", "prefix", "postfix", "attributes", "min", "max", "step", "readonly", "disabled"] },
            "colour": { "value": "text_field", "components": ["label", "required", "tooltip", "description", "placeholder", "prefix", "postfix", "attributes", "readonly", "disabled"] },
            "image": { "value": "intval", "components": ["label", "required", "tooltip", "description", "attributes", "accepts"] },
            "gallery": { "value": "intval", "components": ["label", "required", "tooltip", "description", "attributes", "accepts", "max"] },
            "select": { "value": "text_field", "components": ["label", "required", "tooltip", "description", "placeholder", "prefix", "postfix", "attributes", "options", "readonly", "disabled"] },
            "radio": { "value": "text_field", "components": ["label", "required", "tooltip", "description", "placeholder", "attributes", "options", "disabled"] },
            "button_group": { "value": "text_field", "components": ["label", "required", "tooltip", "description", "placeholder", "attributes", "options", "disabled"] },
            "checkbox": { "value": "text_field", "components": ["label", "required", "tooltip", "description", "placeholder", "attributes", "options", "disabled"] },
            "toggle": { "value": "boolean", "components": ["label", "required", "tooltip", "description", "placeholder", "attributes", "disabled"] },
            "image_toggle": { "value": "text_field", "components": ["multiple", "sortable", "label", "required", "tooltip", "description", "placeholder", "attributes", "children"] },
            "editor": { "value": "wp_kses_post", "components": ["media", "label", "required", "tooltip", "description", "attributes"] },
            "column": { "value": "children", "components": ["column_type", "id"] },
            "hidden": { "value": "text_field", "components": ["required"] },
            "youtube": { "value": "text_field", "components": [] },
            "action": { "value": "text_field", "components": ["label", "required", "tooltip", "description", "action", "attributes"] },
            "search_list": { "value": "text_field", "components": ["label", "required", "tooltip", "description", "attributes", "placeholder", "options", "max"] },
            "repeater": { "value": "repeater", "components": ["label", "required", "tooltip", "description", "attributes", "children", "min", "max", "row_label", "expanded"] }
        }';
        $fields = json_decode($JSON, true);

        // allow field types to be filterable
        $fields = apply_filters("hd_add_new_field_types", $fields);
        if (!is_array($fields)) {
            $fields = array();
        }

        // NOTE: applied after the filter so custom field types get conditional
        // logic and the class component without having to declare them
        foreach ($fields as $type => $definition) {
            if (!is_array($definition)) {
                unset($fields[$type]);
                _hd_sanitize::log('field type ' . $type . ' is not a valid definition');
                continue;
            }
            if (!isset($definition["components"]) || !is_array($definition["components"])) {
                $fields[$type]["components"] = array();
            }
            foreach (self::SHARED_COMPONENTS as $shared) {
                if (!in_array($shared, $fields[$type]["components"], true)) {
                    array_push($fields[$type]["components"], $shared);
                }
            }
        }

        $this->fields_list = $fields;
    }

    // one sanitizer for the whole render, it holds no per field state and
    // building one per field re-runs a json_decode and a filter pass each time
    private function get_sanitizer(): _hd_sanitize
    {
        if ($this->sanitizer === null) {
            $this->sanitizer = new _hd_sanitize(array(), $this->fields_list);
        }
        return $this->sanitizer;
    }

    // get all form values so we can set defaults and override with given data
    public function get_values(bool $flat = true): array
    {
        $valueArr = $this->get_value_array();
        foreach (array_keys($valueArr) as $k) {
            if (!isset($this->field_values[$k]) || !isset($this->field_values[$k]["value"])) {
                continue;
            }
            $submitted = $this->field_values[$k]["value"];

            if (is_array($submitted)) {
                // an array always overrides the default, minus the empty sentinel
                $clean = array();
                foreach ($submitted as $item) {
                    if ($item === self::NULL_VALUE) {
                        continue;
                    }
                    array_push($clean, $item);
                }
                $valueArr[$k]["value"] = $clean;
            } elseif ($submitted === self::NULL_VALUE) {
                $valueArr[$k]["value"] = ""; // field was cleared, so it beats the default
            } elseif ($submitted !== "") {
                $valueArr[$k]["value"] = $submitted;
            }
        }
        $valueArr = $this->sanitize_repeaters($valueArr);
        $this->sanitize($valueArr, $flat);
        return $this->values;
    }

    // the one sanitizer this instance keeps, rather than a new one per pass.
    // display() and validate() both call get_values(), and a submit calls it
    // again for the values themselves
    private function sanitize(array $values, bool $flat): void
    {
        $sanitize = $this->get_sanitizer();
        $sanitize->returnLabels = $this->returnLabels;
        $this->values = $sanitize->values($flat, $values);
    }

    /* Repeater values
    -- Each row is run through a nested _hd_fields built from the repeater's own
    -- children, so rows are sanitized by exactly the same pipeline as any other
    -- field. _hd_sanitize::repeater() is a pass through once this has run
    ------------------------------------------------------- */
    private function sanitize_repeaters(array $valueArr): array
    {
        $repeaters = $this->get_repeater_fields();
        foreach ($repeaters as $id => $children) {
            if (!isset($valueArr[$id])) {
                continue;
            }
            $rows = isset($valueArr[$id]["value"]) ? $valueArr[$id]["value"] : array();
            if (!is_array($rows) || empty($children)) {
                $valueArr[$id]["value"] = array();
                continue;
            }

            // one instance for every row, get_values() rebuilds its own state each call
            $rowFields = new _hd_fields($children, array(), "");
            $clean = array();
            foreach ($rows as $row) {
                if (!is_array($row)) {
                    continue;
                }
                $rowValues = array();
                foreach ($row as $k => $v) {
                    $rowValues[$k] = array("value" => $v);
                }
                $rowFields->field_values = $rowValues;
                array_push($clean, $rowFields->get_values(true));
            }
            $valueArr[$id]["value"] = $clean;
        }
        return $valueArr;
    }

    // every repeater in the form, as id => child definitions
    private function get_repeater_fields(?array $fields = null, array $found = array()): array
    {
        if ($fields === null) {
            $fields = $this->get_top_level_fields();
        }
        foreach ($fields as $field) {
            if (!is_array($field)) {
                continue;
            }
            if (isset($field["type"]) && $field["type"] === "repeater" && isset($field["id"])) {
                $found[$field["id"]] = array();
                if (isset($field["children"]) && is_array($field["children"])) {
                    $found[$field["id"]] = $field["children"];
                }
                continue; // a repeater's children belong to its rows, not to the form
            }
            if (isset($field["children"]) && is_array($field["children"])) {
                $found = $this->get_repeater_fields($field["children"], $found);
            }
        }
        return $found;
    }

    // the fields the form starts from, flattening the tab wrappers when tabs are used
    private function get_top_level_fields(): array
    {
        // NOTE: loose check, older callers set tabs to false rather than ""
        if (!$this->tabs) {
            return $this->fields;
        }
        $fields = array();
        foreach ($this->fields as $tab) {
            if (is_array($tab) && isset($tab["children"]) && is_array($tab["children"])) {
                $fields = array_merge($fields, $tab["children"]);
            }
        }
        return $fields;
    }

    // creates flat array of id => value
    private function get_value_array(array $values = array(), ?array $fields = null): array
    {
        if ($fields === null) {
            $fields = $this->get_top_level_fields();
        }

        foreach ($fields as $field) {
            if (!is_array($field)) {
                continue;
            }

            $type = isset($field["type"]) ? $field["type"] : "";

            if (isset($field["id"]) && $type !== "") {
                if (isset($values[$field["id"]])) {
                    _hd_sanitize::log('duplicate field id ' . $field["id"] . ', the last one wins');
                }
                $values[$field["id"]] = array(
                    "value" => "",
                    "type" => $type
                );
                if ($type === "repeater") {
                    $values[$field["id"]]["value"] = array();
                }
                if ($this->returnLabels) {
                    if (isset($field["label"])) {
                        $values[$field["id"]]["label"] = $field["label"];
                    }
                }
                if (isset($field["default"])) {
                    $values[$field["id"]]["value"] = $field["default"];
                }
            }

            // a repeater's children describe a row, they are not fields of this form
            if ($type !== "repeater" && isset($field["children"]) && is_array($field["children"])) {
                $values = $this->get_value_array($values, $field["children"]);
            }
        }

        return $values;
    }

    /* Server side validation
    -- required is otherwise enforced in the browser only, so a scripted POST
    -- can save an empty required field. Host AJAX handlers should call this
    -- before persisting anything
    -- @return array of fieldId => message, empty when the form is valid
    ------------------------------------------------------- */
    public function validate(): array
    {
        $errors = array();
        $values = $this->get_values(false);
        $this->check_required($this->get_top_level_fields(), $values, $errors);
        return $errors;
    }

    private function check_required(array $fields, array $values, array &$errors): void
    {
        foreach ($fields as $field) {
            if (!is_array($field)) {
                continue;
            }
            $type = isset($field["type"]) ? $field["type"] : "";

            if (isset($field["id"]) && isset($field["required"]) && $field["required"]) {
                $value = isset($values[$field["id"]]["value"]) ? $values[$field["id"]]["value"] : "";
                $empty = $this->is_empty_value($value);
                if ($type === "image" && (int) $value === 0) {
                    $empty = true; // 0 is a real integer, but it is not an attachment
                }
                if ($empty) {
                    $label = $field["id"];
                    if (isset($field["label"]) && $field["label"] !== "") {
                        $label = wp_strip_all_tags($field["label"]);
                    }
                    /* translators: %s: field label */
                    $errors[$field["id"]] = sprintf(__('%s is required', 'hdfields'), $label);
                }
            }

            if ($type !== "repeater" && isset($field["children"]) && is_array($field["children"])) {
                $this->check_required($field["children"], $values, $errors);
            }
        }
    }

    // NOTE: no type hint, a value can be a scalar or a nested array
    private function is_empty_value($value): bool
    {
        if (is_array($value)) {
            foreach ($value as $item) {
                if (!$this->is_empty_value($item)) {
                    return false;
                }
            }
            return true;
        }
        return ($value === null || $value === "" || $value === false);
    }

    public function display($assets = true): string
    {
        if ($assets) {
            self::enqueue();
        }

        $this->get_values(false);
        $this->html = $this->render();
        if ($this->media) {
            wp_enqueue_media();
        }
        if ($this->code) {
            self::add_script_dependency('code-editor');
        }
        return $this->html;
    }

    /* Late dependencies
    -- script.js runs _hd.init() the moment it is parsed, and it is registered
    -- with no dependencies, so it prints ahead of anything a renderer enqueued
    -- part way down the page. Declaring the dependency here, while the footer is
    -- still unprinted, puts the library back in front of the script that uses it
    ------------------------------------------------------- */
    private static function add_script_dependency(string $handle): void
    {
        if (wp_script_is(self::handle(), 'done')) {
            _hd_sanitize::log(self::handle() . ' was printed before ' . $handle . ' could be added to it, call display() earlier in the page');
            return;
        }
        $script = wp_scripts()->query(self::handle(), 'registered');
        if (!is_object($script) || !isset($script->deps) || !is_array($script->deps)) {
            return;
        }
        if (in_array($handle, $script->deps, true)) {
            return;
        }
        array_push($script->deps, $handle);
    }

    private function render(array $fields = array()): string
    {
        if (empty($fields)) {
            $fields = $this->fields;
        }

        $html = "";
        if (!$this->tabs || $this->tabs === "") {
            $html = $this->render_fields($fields);
        } else {
            $html .= $this->render_tabs($fields);
        }
        return $html;
    }

    private function render_tabs(array $fields): string
    {
        $html = '<div class = "hd_tabs_anchor"></div>';

        // tab nav
        if ($this->tabs === "vertical") {
            $html .= '<div class = "hd_content_tabs">';
            $logo = plugins_url("../../assets/images/hd-logo.png", __FILE__);

            $html .= '<div class="hd_tab_nav_wrapper">';
            if (is_string($logo) && $logo !== "") {
                $html .= '<div class = "hd_logo">
						<span class="hd_logo_tooltip">
							<img src="' . esc_url($logo) . '" alt="' . esc_attr__('Logo', 'hdfields') . '">
						</span>
					</div>';
            }
            $html .= '<div class = "hd_tab_nav" role="tablist">';
        } else {
            $html .= '<div class = "hd_content_tabs hd_content_tabs_' . esc_attr($this->tabs) . '">';
            $html .= '<div class="hd_tab_nav_wrapper">
					<div class = "hd_tab_nav" role="tablist">';
        }

        $tabType = $this->tabs; // keep it so this instance can be rendered again
        $this->tabs = ""; // reset for tab children

        $i = 0;
        foreach ($fields as $tab) {
            if (!is_array($tab) || !isset($tab["id"]) || !isset($tab["label"])) {
                continue;
            }
            $active = "";
            $selected = "false";
            if ($i === 0) {
                $active = "hd_tab_nav_item_active";
                $selected = "true";
            }
            $html .= '<div role="tab" aria-selected="' . esc_attr($selected) . '" aria-controls="hd_tab_content_' . esc_attr($tab["id"]) . '" class="hd_tab_nav_item hd_kb ' . esc_attr($active) . '" tabindex = "0" data-id="' . esc_attr($tab["id"]) . '">' . esc_html($tab["label"]) . '</div>';
            $i++;
        }

        $html .= '</div></div>';

        // tab content
        $html .= '<div class = "hd_tab_content">';
        $i = 0;
        foreach ($fields as $tab) {
            if (!is_array($tab) || !isset($tab["id"]) || !isset($tab["label"])) {
                continue;
            }
            $active = "";
            if ($i === 0) {
                $active = "hd_tab_content_section_active";
            }
            $children = array();
            if (isset($tab["children"]) && is_array($tab["children"])) {
                $children = $tab["children"];
            }
            $html .= '<div id = "hd_tab_content_' . esc_attr($tab["id"]) . '" role="tabpanel" class = "hd_tab_content_section ' . esc_attr($active) . '">';
            $html .= '<h2 class="hd_tab_heading">' . esc_html($tab["label"]) . '</h2>';
            $html .= $this->render_fields($children);
            $html .= '</div>';
            $i++;
        }
        $html .= '</div>';
        $html .= '</div>';

        $this->tabs = $tabType;
        return $html;
    }

    private function render_fields(array $fields): string
    {
        $html = "";

        $no_id = $this->get_no_id_types();
        $sanitize = $this->get_sanitizer();

        foreach ($fields as $field) {
            if (!is_array($field) || !isset($field["type"])) {
                continue;
            }

            // sanitize field data
            $field = $sanitize->fields($field);    // get sanitized field (value + components)

            $method = "render_" . $field["type"];
            if (isset($field["id"]) || in_array($field["type"], $no_id)) {
                $html .= '<div ' . $this->get_wrapper_attributes($field) . '>';
                if (method_exists($this, $method)) {
                    $field = $this->create_components($field);
                    $html .= $this->$method($field);
                } else {
                    if (function_exists($method)) {
                        $field = $this->create_components($field);
                        $field["value"] = $this->get_value($field);
                        // NOTE: the instance is handed over as a second argument so a
                        // custom type can nest. A renderer that only declares one
                        // argument ignores it, so this stays backward compatible
                        $html .= $method($field, $this);
                    } else {
                        $html .= $this->render_field_not_found($field);
                    }
                }
                $html .= '</div>';
            } else {
                _hd_sanitize::log('field of type ' . $field["type"] . ' has no id, so it was skipped');
            }
        }
        return $html;
    }

    /* Types that render without an id
    -- The four built in ones carry no value, so there is nothing to key. A type
    -- registered through hd_add_new_field_types can say the same of itself with
    -- "no_id": true, which is what a container that is only a layout wrapper
    -- wants: an id it does not need would otherwise appear in get_values() as an
    -- empty entry standing for nothing
    ------------------------------------------------------- */
    private function get_no_id_types(): array
    {
        $types = array(
            "column",
            "divider",
            "heading",
            "content"
        );

        foreach ($this->fields_list as $type => $definition) {
            if (!is_array($definition) || empty($definition["no_id"])) {
                continue;
            }
            if (!in_array($type, $types, true)) {
                array_push($types, $type);
            }
        }
        return $types;
    }

    /* Nesting for a custom field type
    -- render_fields() is private, so a type registered through
    -- hd_add_new_field_types has no way of its own to draw its children. It is
    -- handed the instance as a second argument, and this is what it calls with
    -- whatever it found in the children component
    ------------------------------------------------------- */
    public function render_children(array $fields): string
    {
        return $this->render_fields($fields);
    }

    // the hd_input_item wrapper, which carries the custom class and any conditions
    private function get_wrapper_attributes(array $field): string
    {
        $class = "hd_input_item";
        if (isset($field["class"]) && is_string($field["class"]) && $field["class"] !== "") {
            $class .= " " . $field["class"];
        }
        $html = 'class="' . esc_attr($class) . '"';

        if (!empty($field["conditions"]) && is_array($field["conditions"])) {
            $conditions = wp_json_encode($field["conditions"]);
            if ($conditions !== false) {
                $html .= ' data-conditions="' . esc_attr($conditions) . '"';
            }
        }
        return $html;
    }

    private function create_components(array $field): array
    {
        $type = $field["type"];

        $components = array();
        if (isset($this->fields_list[$type]["components"]) && is_array($this->fields_list[$type]["components"])) {
            $components = $this->fields_list[$type]["components"];
        }

        // components whose value is always a list, so renderers can count() and foreach them
        $component_arrays = array(
            "options",
            "attributes",
            "children",
            "conditions"
        );

        foreach ($components as $component) {
            if (!isset($field[$component])) {
                // set component value
                if (in_array($component, $component_arrays)) {
                    $field[$component] = array();
                } else {
                    $field[$component] = "";
                }
            }
        }

        // list of fields whose value is an array
        $field_arrays = array(
            "checkbox",
            "gallery",
            "image_toggle",
            "search_list",
            "repeater"
        ); // TODO: should make filterable for custom fields?

        if (!isset($field["value"])) {
            if (in_array($field["type"], $field_arrays)) {
                $field["value"] = array();
            } else {
                $field["value"] = "";
            }
        }
        if (!isset($field["default"])) {
            if (in_array($field["type"], $field_arrays)) {
                $field["default"] = array();
            } else {
                $field["default"] = "";
            }
        }
        return $field;
    }


    /* Render Components
    ------------------------------------------------------- */

    // NOTE: no return type, a value can be a string, a number, or an array
    public function get_value(array $field)
    {
        if (!isset($field["id"])) {
            return "";
        }
        // a repeater row supplies its own values, keyed by the namespaced child id
        if (array_key_exists($field["id"], $this->value_overlay)) {
            $overlay = $this->value_overlay[$field["id"]];
            return ($overlay === null) ? "" : $overlay;
        }
        if (isset($this->values[$field["id"]]["value"])) {
            return $this->values[$field["id"]]["value"];
        }
        return "";
    }

    // NOTE: public from here down, a custom field type registered through
    // hd_add_new_field_types renders outside the class and needs these to
    // produce markup that matches the built in types
    public function get_required_label(array $field): string
    {
        $html = "";
        if (!isset($field["required"])) {
            $field["required"] = false;
        }
        if ($field["required"] == true) {
            $html = '<span class="hd_required_icon"></span>';
        }
        return $html;
    }

    public function get_tooltip(array $field): string
    {
        if (!isset($field["tooltip"]) || $field["tooltip"] == "") {
            return "";
        }
        // NOTE: tooltip is sanitized with wp_kses, the markup is intentional
        $html = '<span class = "hd_tooltip_item">?<span class = "hd_tooltip"><div class = "hd_tooltip_content">' . $field["tooltip"] . '</div></span></span>';
        return $html;
    }

    public function get_label(array $field): string
    {
        if (!isset($field["label"]) || $field["label"] === "") {
            return "";
        }
        $id = isset($field["id"]) ? $field["id"] : "";
        $required = $this->get_required_label($field);
        $tooltip = $this->get_tooltip($field);
        // NOTE: label is sanitized with wp_kses, the markup is intentional
        $html = '<label class="hd_input_label" for="' . esc_attr($id) . '">' . $required . $field["label"] . $tooltip . '</label>';
        if (!isset($field["hasParent"]) || $field["hasParent"] !== true) {
            $html .= $this->get_description($field);
        }
        return $html;
    }

    public function get_description(array $field, bool $after = false): string
    {
        if (!isset($field["description"])) {
            return "";
        }
        if ($after && $field["description"] == "") {
            return "";
        }
        if ($after && (!isset($field["hasParent"]) || (isset($field["hasParent"]) && $field["hasParent"] !== true))) {
            return "";
        }
        $afterClass = "";
        if ($after) {
            $afterClass = "hd_input_description_after";
        }
        // NOTE: description is sanitized with wp_kses_post, the markup is intentional
        return '<div class = "hd_input_description ' . $afterClass . '">' . $field["description"] . '</div>';
    }

    public function get_attributes(array $field): string
    {
        if (empty($field["attributes"]) || !is_array($field["attributes"])) {
            return "";
        }
        $html = "";
        foreach ($field["attributes"] as $a) {
            if (!is_array($a) || !isset($a["name"]) || !is_string($a["name"]) || $a["name"] === "") {
                continue;
            }
            if (self::is_blocked_attribute($a["name"])) {
                _hd_sanitize::log('the attribute ' . $a["name"] . ' cannot be set on a field, so it was dropped');
                continue;
            }
            if (!isset($a["value"]) || $a["value"] === "") {
                $html .= esc_attr($a["name"]) . " ";
            } else {
                $html .= esc_attr($a["name"]) . ' = "' . esc_attr($a["value"]) . '" ';
            }
        }
        return $html;
    }

    /* Attributes that are not attributes
    -- The value is escaped, but the name is whatever was typed into the
    -- attributes box, and an onclick is a perfectly well escaped way to put
    -- script on the page. This box is for autocapitalize and inputmode, not for
    -- writing handlers, and a host that really does want one can say so
    ------------------------------------------------------- */
    private static function is_blocked_attribute(string $name): bool
    {
        // asked once. A radio group runs this for every attribute of every
        // option, and the answer cannot change part way through a render
        static $blocked = null;
        if ($blocked === null) {
            /**
             * Filters the attribute names a field definition may not set.
             *
             * Any name opening with "on" is refused whatever this contains.
             *
             * @param array $blocked Lower case attribute names.
             */
            $blocked = apply_filters('hd_blocked_attributes', array("formaction", "srcdoc", "xlink:href"));
            if (!is_array($blocked)) {
                $blocked = array();
            }
        }

        $name = strtolower(trim($name));
        return (strpos($name, "on") === 0 || in_array($name, $blocked, true));
    }

    /* Native input attributes
    -- Emits only the components a given renderer asks for, so min on a date
    -- field and min on a number field can share one helper
    ------------------------------------------------------- */
    public function get_input_attributes(array $field, array $keys): string
    {
        // these render as a bare attribute when true, rather than name="value"
        $flags = array("readonly", "disabled");

        $html = "";
        foreach ($keys as $key) {
            if (!isset($field[$key])) {
                continue;
            }
            if (in_array($key, $flags, true)) {
                if ($field[$key]) {
                    $html .= esc_attr($key) . ' ';
                }
                continue;
            }
            if ($field[$key] === "" || $field[$key] === null || is_array($field[$key])) {
                continue;
            }
            $html .= esc_attr($key) . '="' . esc_attr($field[$key]) . '" ';
        }
        return $html;
    }

    public function get_fix(array $field, string $html): string
    {
        $prefix = (isset($field["prefix"]) && is_string($field["prefix"])) ? $field["prefix"] : "";
        $postfix = (isset($field["postfix"]) && is_string($field["postfix"])) ? $field["postfix"] : "";

        if ($prefix !== "") {
            $html = '<div class = "hd_prefix"><div class = "hd_fix">' . esc_html($prefix) . '</div>' . $html . '</div>';
        } elseif ($postfix !== "") {
            $html = '<div class = "hd_postfix">' . $html . '<div class = "hd_fix">' . esc_html($postfix) . '</div></div>';
        }
        return $html;
    }

    // options are user defined, so never assume they are shaped correctly
    public function get_options(array $field): array
    {
        $options = array();
        if (isset($field["options"]) && is_array($field["options"])) {
            foreach ($field["options"] as $option) {
                if (!is_array($option) || !isset($option["value"])) {
                    continue;
                }
                if (!isset($option["label"])) {
                    $option["label"] = "";
                }
                array_push($options, $option);
            }
        }

        /**
         * Filters the option list for a field.
         *
         * Fires for every field that has options: select, radio, button_group,
         * checkbox and search_list.
         *
         * @param array $options Normalised options, each with a value and a label.
         * @param array $field   The full field definition.
         */
        $options = apply_filters("hd_field_options", $options, $field);
        if (!is_array($options)) {
            return array();
        }

        // the filter is host code, so normalise whatever comes back out of it
        $clean = array();
        foreach ($options as $option) {
            if (!is_array($option) || !isset($option["value"])) {
                continue;
            }
            if (!isset($option["label"])) {
                $option["label"] = "";
            }
            array_push($clean, $option);
        }
        return $clean;
    }

    // the label shown for an option, plus its tooltip
    private function get_option_label(array $option): string
    {
        $label = esc_html($option["label"]);
        if (isset($option["tooltip"]) && $option["tooltip"] !== "") {
            $label .= $this->get_tooltip($option);
        }
        return $label;
    }

    // NOTE: option attributes use the same [{"name": "", "value": ""}]
    // shape as field attributes, and are escaped by get_attributes()
    private function get_option_attributes(array $option): string
    {
        if (!isset($option["attributes"])) {
            return "";
        }
        return $this->get_attributes(array("attributes" => $option["attributes"]));
    }

    /* Render fields
    ------------------------------------------------------- */

    private function render_field_not_found(array $field): string
    {
        return 'render function for field type ' . esc_html($field["type"]) . ' not found';
    }

    private function render_column(array $field): string
    {
        $html = "";
        $id = "";
        if (isset($field["id"]) && $field["id"] !== "") {
            $id = 'id = "' . esc_attr($field["id"]) . '"';
        }

        // the stylesheet only defines these, anything else renders unstyled
        $allowed = array("1-1", "1-2", "2-1", "1-1-1", "1-1-1-1");
        if ($field["column_type"] !== "" && !in_array($field["column_type"], $allowed, true)) {
            _hd_sanitize::log('unknown column_type ' . $field["column_type"] . ', it has no stylesheet rule');
        }

        if (!empty($field["children"]) && is_array($field["children"])) {
            $html .= '<div class = "hd_cols hd_cols_' . esc_attr($field["column_type"]) . '" ' . $id . '>';
            foreach ($field["children"] as $child) {
                if (!is_array($child)) {
                    continue;
                }
                $child["hasParent"] = true;
                $html .= $this->render(array($child));
            }
            $html .= '</div>';
        }
        return $html;
    }

    private function render_heading(array $field): string
    {
        $allowed = array("h1", "h2", "h3", "h4", "h5", "h6");
        $field["heading_type"] = strtolower($field["heading_type"]);
        if (!in_array($field["heading_type"], $allowed)) {
            $field["heading_type"] = "H2";
        }
        if (!isset($field["id"])) {
            $field["id"] = "";
        }
        // NOTE: heading_content is sanitized with wp_kses, the markup is intentional
        return '<' . esc_attr($field["heading_type"]) . ' id = "' . esc_attr($field["id"]) . '">' . $field["heading_content"] . '</' . esc_attr($field["heading_type"]) . '>';
    }

    private function render_content(array $field): string
    {
        // NOTE: content is sanitized with wp_kses_post, the markup is intentional
        return $field["content"];
    }

    private function render_divider(array $field): string
    {
        if (!isset($field["label"]) || $field["label"] === "") {
            return '<hr/>';
        }
        // NOTE: label is sanitized with wp_kses, the markup is intentional
        return '<div class = "hd_divider"><span>' . $field["label"] . '</span></div>';
    }

    private function render_text(array $field): string
    {
        $value = $this->get_value($field);
        $html = "";
        $html .= $this->get_label($field);
        $required = "";
        if ($field["required"]) {
            $required = "required";
        }
        $attributes = $this->get_attributes($field);
        $native = $this->get_input_attributes($field, array("maxlength", "pattern", "autocomplete", "readonly", "disabled"));

        $input = '<input type="text" data-type="text" data-required="' . $required . '" ' . $attributes . $native . ' class="hderp hd_input" id="' . esc_attr($field["id"]) . '" value="' . esc_attr($value) . '" placeholder="' . esc_attr($field["placeholder"]) . '">';

        $html .= $this->get_fix($field, $input);
        $html .= $this->get_description($field, true);
        return $html;
    }

    private function render_email(array $field): string
    {
        $value = $this->get_value($field);
        $html = "";
        $html .= $this->get_label($field);
        $required = "";
        if ($field["required"]) {
            $required = "required";
        }
        $attributes = $this->get_attributes($field);
        $native = $this->get_input_attributes($field, array("maxlength", "pattern", "autocomplete", "readonly", "disabled"));

        $input = '<input type="email" data-type="email" data-required="' . $required . '" ' . $attributes . $native . ' class="hderp hd_input" id="' . esc_attr($field["id"]) . '" value="' . esc_attr($value) . '" placeholder="' . esc_attr($field["placeholder"]) . '">';

        $html .= $this->get_fix($field, $input);
        $html .= $this->get_description($field, true);
        return $html;
    }

    private function render_tel(array $field): string
    {
        $value = $this->get_value($field);
        $html = "";
        $html .= $this->get_label($field);
        $required = "";
        if ($field["required"]) {
            $required = "required";
        }
        $attributes = $this->get_attributes($field);
        $native = $this->get_input_attributes($field, array("maxlength", "pattern", "autocomplete", "readonly", "disabled"));

        $input = '<input type="tel" data-type="tel" data-required="' . $required . '" ' . $attributes . $native . ' class="hderp hd_input" id="' . esc_attr($field["id"]) . '" value="' . esc_attr($value) . '" placeholder="' . esc_attr($field["placeholder"]) . '">';

        $html .= $this->get_fix($field, $input);
        $html .= $this->get_description($field, true);
        return $html;
    }

    /* Password
    -- The stored value is never echoed back into the markup. An empty submit
    -- means "unchanged", which the host has to honour when it saves
    ------------------------------------------------------- */
    private function render_password(array $field): string
    {
        $value = $this->get_value($field);
        $hasValue = ($value !== "" && $value !== null) ? "1" : "0";

        $html = "";
        $html .= $this->get_label($field);
        $required = "";
        if ($field["required"]) {
            $required = "required";
        }
        $attributes = $this->get_attributes($field);
        $native = $this->get_input_attributes($field, array("maxlength", "pattern", "autocomplete", "readonly", "disabled"));

        $placeholder = $field["placeholder"];
        if ($hasValue === "1" && $placeholder === "") {
            $placeholder = __('unchanged', 'hdfields');
        }

        $input = '<input type="password" data-type="password" data-required="' . $required . '" data-has-value="' . esc_attr($hasValue) . '" ' . $attributes . $native . ' class="hderp hd_input hd_password" id="' . esc_attr($field["id"]) . '" value="" placeholder="' . esc_attr($placeholder) . '">';
        // NOTE: a real button, so no hd_kb. The browser already activates it from the keyboard
        $input .= '<button type="button" class="hd_fix hd_password_reveal" data-id="' . esc_attr($field["id"]) . '" title="' . esc_attr__('Show password', 'hdfields') . '" aria-label="' . esc_attr__('Show password', 'hdfields') . '">&#x1F441;</button>';

        $html .= '<div class = "hd_postfix">' . $input . '</div>';
        $html .= $this->get_description($field, true);
        return $html;
    }

    private function render_website(array $field): string
    {
        $value = $this->get_value($field);
        $html = "";
        $html .= $this->get_label($field);
        $required = "";
        if ($field["required"]) {
            $required = "required";
        }
        $attributes = $this->get_attributes($field);
        $native = $this->get_input_attributes($field, array("maxlength", "pattern", "autocomplete", "readonly", "disabled"));
        if ($field["placeholder"] == "") {
            $field["placeholder"] = "https://";
        }

        $input = '<input type="text" data-type="website" data-required="' . $required . '" ' . $attributes . $native . ' class="hderp hd_input" id="' . esc_attr($field["id"]) . '" value="' . esc_attr($value) . '" placeholder="' . esc_attr($field["placeholder"]) . '">';

        $html .= $this->get_fix($field, $input);
        $html .= $this->get_description($field, true);
        return $html;
    }

    private function render_integer(array $field): string
    {
        $value = $this->get_value($field);

        $html = "";
        $html .= $this->get_label($field);
        $required = "";
        if ($field["required"]) {
            $required = "required";
        }
        $attributes = $this->get_attributes($field);
        $native = $this->get_input_attributes($field, array("min", "max", "step", "readonly", "disabled"));

        $input = '<input type="number" data-type="integer" data-required="' . $required . '" ' . $attributes . $native . ' class="hderp hd_input" id="' . esc_attr($field["id"]) . '" value="' . esc_attr($value) . '" placeholder="' . esc_attr($field["placeholder"]) . '">';

        $html .= $this->get_fix($field, $input);
        $html .= $this->get_description($field, true);
        return $html;
    }

    private function render_float(array $field): string
    {
        $value = $this->get_value($field);
        $html = "";
        $html .= $this->get_label($field);
        $required = "";
        if ($field["required"]) {
            $required = "required";
        }
        $attributes = $this->get_attributes($field);

        // without a step the browser defaults to 1 and marks every decimal invalid
        if (!isset($field["step"]) || $field["step"] === "") {
            $field["step"] = "any";
        }
        $native = $this->get_input_attributes($field, array("min", "max", "step", "readonly", "disabled"));

        $input = '<input type="number" data-type="float" data-required="' . $required . '" ' . $attributes . $native . ' class="hderp hd_input" id="' . esc_attr($field["id"]) . '" value="' . esc_attr($value) . '" placeholder="' . esc_attr($field["placeholder"]) . '">';

        $html .= $this->get_fix($field, $input);
        $html .= $this->get_description($field, true);
        return $html;
    }

    private function render_currency(array $field): string
    {
        $currency = array(
            "prefix" => '$',
            "postfix" => ""
        );

        /**
         * Filters the site wide currency prefix and postfix.
         *
         * @param array $currency Array with a prefix and a postfix key.
         */
        $currency = apply_filters("hd_currency", $currency);
        // NOTE: _hdf_currency is the legacy name, kept so existing sites keep working
        $currency = apply_filters("_hdf_currency", $currency);
        if (!is_array($currency)) {
            $currency = array();
        }

        // a prefix or postfix set on the field itself wins over the site wide currency
        if (isset($field["prefix"]) && $field["prefix"] !== "") {
            $currency["prefix"] = $field["prefix"];
        }
        if (isset($field["postfix"]) && $field["postfix"] !== "") {
            $currency["prefix"] = "";
            $currency["postfix"] = $field["postfix"];
        }

        $value = $this->get_value($field);
        $html = "";
        $html .= $this->get_label($field);
        $required = "";
        if ($field["required"]) {
            $required = "required";
        }
        $attributes = $this->get_attributes($field);

        // money has two decimal places, so the default step of 1 is never right
        if (!isset($field["step"]) || $field["step"] === "") {
            $field["step"] = "0.01";
        }
        $native = $this->get_input_attributes($field, array("min", "max", "step", "readonly", "disabled"));

        if (!isset($field["placeholder"]) || $field["placeholder"] == "") {
            $field["placeholder"] = "0.00";
        }

        $input = '<input type="number" data-type="currency" data-required="' . $required . '" ' . $attributes . $native . ' class="hderp hd_input" id="' . esc_attr($field["id"]) . '" value="' . esc_attr($value) . '" placeholder="' . esc_attr($field["placeholder"]) . '">';

        $html .= $this->get_fix($currency, $input);
        $html .= $this->get_description($field, true);
        return $html;
    }

    private function render_range(array $field): string
    {
        $value = $this->get_value($field);
        $html = "";
        $html .= $this->get_label($field);
        $required = "";
        if ($field["required"]) {
            $required = "required";
        }
        $attributes = $this->get_attributes($field);

        if (!isset($field["min"]) || $field["min"] === "") {
            $field["min"] = "0";
        }
        if (!isset($field["max"]) || $field["max"] === "") {
            $field["max"] = "100";
        }
        if (!isset($field["step"]) || $field["step"] === "") {
            $field["step"] = "1";
        }
        if ($value === "" || $value === null || is_array($value)) {
            $value = $field["min"];
        }
        $native = $this->get_input_attributes($field, array("min", "max", "step", "readonly", "disabled"));

        $input = '<div class = "hd_range">';
        $input .= '<input type="range" data-type="range" data-required="' . $required . '" ' . $attributes . $native . ' class="hderp hd_input_range" id="' . esc_attr($field["id"]) . '" value="' . esc_attr($value) . '">';
        $input .= '<output class = "hd_range_output" for="' . esc_attr($field["id"]) . '">' . esc_html($value) . '</output>';
        $input .= '</div>';

        $html .= $this->get_fix($field, $input);
        $html .= $this->get_description($field, true);
        return $html;
    }

    private function render_textarea(array $field): string
    {
        $value = $this->get_value($field);
        $html = "";
        $html .= $this->get_label($field);
        $required = "";
        if ($field["required"]) {
            $required = "required";
        }
        $attributes = $this->get_attributes($field);
        $native = $this->get_input_attributes($field, array("maxlength", "readonly", "disabled"));

        $html .= '<textarea data-type="textarea" data-required="' . $required . '" ' . $attributes . $native . ' rows = "8" class="hderp hd_input" id="' . esc_attr($field["id"]) . '" placeholder="' . esc_attr($field["placeholder"]) . '">' . esc_textarea($value) . '</textarea>';
        $html .= $this->get_description($field, true);
        return $html;
    }

    private function render_textarea_code(array $field): string
    {
        $value = $this->get_value($field);
        if ($value !== "" && is_string($value)) {
            // the sanitizer escapes on read as well as on save, and legacy rows may
            // carry several layers, so unwind fully before esc_textarea re-escapes once
            // NOTE: ENT_QUOTES has to be explicit. It matches esc_html, and before
            // PHP 8.1 the default here was ENT_COMPAT, which leaves &#039; alone
            $previous = "";
            while ($value !== $previous) {
                $previous = $value;
                $value = htmlspecialchars_decode($value, ENT_QUOTES);
            }
        }
        $html = "";
        $html .= $this->get_label($field);
        $required = "";
        if ($field["required"]) {
            $required = "required";
        }
        $attributes = $this->get_attributes($field);
        $native = $this->get_input_attributes($field, array("maxlength", "readonly", "disabled"));
        $code = $this->get_code_editor_attribute($field);

        $html .= '<textarea data-type="textarea_code" data-required="' . $required . '" ' . $attributes . $native . $code . ' rows = "8" class="hderp hd_input hd_code" id="' . esc_attr($field["id"]) . '" placeholder="' . esc_attr($field["placeholder"]) . '">' . esc_textarea($value) . '</textarea>';
        $html .= $this->get_description($field, true);
        return $html;
    }

    /* Code editor
    -- WordPress ships CodeMirror, and wp_enqueue_code_editor both enqueues it
    -- and hands back the settings for this instance. It returns false when the
    -- user has turned syntax highlighting off, and then the plain textarea stands
    ------------------------------------------------------- */
    private function get_code_editor_attribute(array $field): string
    {
        if (!isset($field["language"]) || $field["language"] === "") {
            return "";
        }
        if (!function_exists('wp_enqueue_code_editor')) {
            return "";
        }
        $settings = wp_enqueue_code_editor(array("type" => $this->get_code_mime($field["language"])));
        if ($settings === false) {
            return "";
        }
        $settings = wp_json_encode($settings);
        if ($settings === false) {
            return "";
        }
        // display() reads this once the whole form is rendered, the same way it
        // handles the media library
        $this->code = true;
        return ' data-code-editor="' . esc_attr($settings) . '"';
    }

    private function get_code_mime(string $language): string
    {
        $map = array(
            "css" => "text/css",
            "scss" => "text/x-scss",
            "js" => "text/javascript",
            "javascript" => "text/javascript",
            "json" => "application/json",
            "html" => "text/html",
            "php" => "application/x-httpd-php",
            "sql" => "text/x-sql",
            "xml" => "text/xml"
        );
        $language = strtolower($language);
        return isset($map[$language]) ? $map[$language] : "text/plain";
    }

    private function render_select(array $field): string
    {
        $value = $this->get_value($field);
        $options = $this->get_options($field);
        $html = "";
        $html .= $this->get_label($field);
        $required = "";
        if ($field["required"]) {
            $required = "required";
        }
        $attributes = $this->get_attributes($field);
        $native = $this->get_input_attributes($field, array("readonly", "disabled"));

        $input = '<select data-type="select" data-required="' . $required . '" class="hderp hd_input" id="' . esc_attr($field["id"]) . '" ' . $attributes . $native . '>';
        if ($field["placeholder"] !== "") {
            $input .= '<option value = "">' . esc_html($field["placeholder"]) . '</option>';
        } else {
            if ($required === "required") {
                $input .= '<option value = "">- - -</option>';
            }
        }

        // options carrying a group key are wrapped in an optgroup
        $group = "";
        foreach ($options as $option) {
            $optionGroup = (isset($option["group"]) && is_string($option["group"])) ? $option["group"] : "";
            if ($optionGroup !== $group) {
                if ($group !== "") {
                    $input .= '</optgroup>';
                }
                if ($optionGroup !== "") {
                    $input .= '<optgroup label="' . esc_attr($optionGroup) . '">';
                }
                $group = $optionGroup;
            }

            $selected = "";
            if ($option["value"] == $value) {
                $selected = "selected";
            }
            $input .= '<option value = "' . esc_attr($option["value"]) . '" ' . esc_attr($selected) . '>' . esc_html($option["label"]) . '</option>';
        }
        if ($group !== "") {
            $input .= '</optgroup>';
        }
        $input .= '</select>';

        $html .= $this->get_fix($field, $input);
        $html .= $this->get_description($field, true);
        return $html;
    }

    private function render_radio(array $field): string
    {
        return $this->render_radio_group($field, "radio", "hd_input_radio");
    }

    // same value shape and behaviour as radio, drawn as a segmented control
    private function render_button_group(array $field): string
    {
        return $this->render_radio_group($field, "button_group", "hd_input_radio hd_button_group");
    }

    /* Radio group
    -- NOTE: the inputs are checkboxes with script.js enforcing exclusivity, not
    -- native radios. role="radiogroup" and aria-checked are what tell a screen
    -- reader what this really is
    ------------------------------------------------------- */
    private function render_radio_group(array $field, string $type, string $class): string
    {
        $value = $this->get_value($field);
        $options = $this->get_options($field);
        $html = "";
        $html .= $this->get_label($field);
        $required = "";
        if ($field["required"]) {
            $required = "required";
        }
        // NOTE: field level attributes stay on each input here rather than moving
        // to the wrapper, because existing sites use them to set things like disabled
        $attributes = $this->get_attributes($field);
        $native = $this->get_input_attributes($field, array("disabled"));

        $html .= '<div data-type="' . esc_attr($type) . '" data-required="' . esc_attr($required) . '" role="radiogroup" class="hderp ' . esc_attr($class) . '" id="' . esc_attr($field["id"]) . '">';
        $i = 0;
        foreach ($options as $option) {
            $checked = "";
            $ariaChecked = "false";
            if ($option["value"] == $value) {
                $checked = 'checked';
                $ariaChecked = "true";
            }
            $label = $this->get_option_label($option);
            $oAttributes = $this->get_option_attributes($option);

            $html .= '<div class="hd_input_row" role="radio" aria-checked="' . esc_attr($ariaChecked) . '" ' . $oAttributes . '>
		<label class="hd_label_input" data-type="radio" data-id="' . esc_attr($field["id"]) . '" for="' . esc_attr($field["id"]) . $i . '">
			<div class="hd_options_check">
				<input type="checkbox" title="' . esc_attr($option["label"]) . '" data-id="' . esc_attr($field["id"]) . '" class="hd_option hd_radio_input" data-type="radio" value="' . esc_attr($option["value"]) . '" name="' . esc_attr($field["id"]) . $i . '" autocomplete="off" ' . $attributes . $native . ' id="' . esc_attr($field["id"]) . $i . '" ' . $checked . '>
				<span class="hd_toggle"><span class="hd_aria_label">' . esc_html($option["label"]) . '</span></span>
			</div>
			' . $label . '
		</label>';

            if (isset($option["description"]) && $option["description"] !== "") {
                $html .= '<span class = "hd_option_description">' . esc_html($option["description"]) . '</span>';
            }

            $html .= '</div>';
            $i++;
        }
        $html .= '</div>';
        $html .= $this->get_description($field, true);
        return $html;
    }

    private function render_checkbox(array $field): string
    {
        $value = $this->get_value($field);
        if (!is_array($value)) {
            $value = array();
        }
        $options = $this->get_options($field);

        $html = "";
        $html .= $this->get_label($field);
        $required = "";
        if ($field["required"]) {
            $required = "required";
        }
        $attributes = $this->get_attributes($field);
        $native = $this->get_input_attributes($field, array("disabled"));

        $columns = "";
        if (count($options) > 30) {
            $columns = "hd_cols hd_cols_fit hd_cols_1-1";
        }

        $html .= '<div data-type="checkbox" data-required="' . $required . '" class="hderp hd_input_checkbox ' . esc_attr($columns) . '" id="' . esc_attr($field["id"]) . '" ' . $attributes . $native . '>';
        $i = 0;
        foreach ($options as $option) {
            $checked = "";
            if (in_array($option["value"], $value)) {
                $checked = 'checked';
            }
            $label = $this->get_option_label($option);
            $oAttributes = $this->get_option_attributes($option);

            $html .= '<div class="hd_input_row" ' . $oAttributes . '>
		<label class="hd_label_input" data-type="checkbox" data-id="' . esc_attr($field["id"]) . '" for="' . esc_attr($field["id"]) . $i . '">
            <div class="hd_options_check">
				<input type="checkbox" title="' . esc_attr($option["label"]) . '" data-id="' . esc_attr($field["id"]) . '" class="hd_option hd_check_input" data-type="checkbox" value="' . esc_attr($option["value"]) . '" name="' . esc_attr($field["id"]) . $i . '" autocomplete="off" id="' . esc_attr($field["id"]) . $i . '" ' . $checked . '>
				<span class="hd_toggle"><span class="hd_aria_label">' . esc_html($option["label"]) . '</span></span>
			</div>
			' . $label . '
		</label>';

            if (isset($option["description"]) && $option["description"] !== "") {
                $html .= '<span class = "hd_option_description">' . esc_html($option["description"]) . '</span>';
            }

            $html .= '</div>';

            $i++;
        }
        $html .= '</div>';
        $html .= $this->get_description($field, true);
        return $html;
    }

    /* Toggle
    -- A single on or off, stored as a real boolean. A checkbox field with one
    -- option stores an array, which is rarely what a yes or no question wants
    ------------------------------------------------------- */
    /* Toggle text
    -- placeholder on a toggle is the text beside the switch. It is either a
    -- plain string, which stands in both states, or an "on" and "off" pair
    -- that swaps as the switch is thrown. Returns the text to print now, plus
    -- the pair for script.js, or a null pair when there is nothing to swap
    ------------------------------------------------------- */
    private function get_toggle_text(array $field, bool $checked): array
    {
        $none = array("text" => "", "on" => null, "off" => null);
        $placeholder = isset($field["placeholder"]) ? $field["placeholder"] : "";

        if (!is_array($placeholder)) {
            $none["text"] = (string) $placeholder;
            return $none;
        }
        if (!isset($placeholder["on"]) && !isset($placeholder["off"])) {
            _hd_sanitize::log('toggle ' . $field["id"] . ' has an array placeholder with no "on" or "off" key');
            return $none;
        }

        $on = isset($placeholder["on"]) ? (string) $placeholder["on"] : "";
        $off = isset($placeholder["off"]) ? (string) $placeholder["off"] : "";
        return array(
            "text" => $checked ? $on : $off,
            "on" => $on,
            "off" => $off
        );
    }

    private function render_toggle(array $field): string
    {
        $value = $this->get_value($field);
        $checked = "";
        $ariaChecked = "false";
        if ($value === true || $value === "1" || $value === 1 || $value === "true") {
            $checked = "checked";
            $ariaChecked = "true";
        }

        $html = "";
        $html .= $this->get_label($field);
        $required = "";
        if ($field["required"]) {
            $required = "required";
        }
        $attributes = $this->get_attributes($field);
        $native = $this->get_input_attributes($field, array("disabled"));

        // placeholder doubles as the text beside the switch
        $state = $this->get_toggle_text($field, $checked !== "");
        $text = $state["text"];

        // only a state aware placeholder carries the pair, so a plain string
        // gives script.js nothing to swap and the text stands as written
        $states = "";
        if ($state["on"] !== null) {
            $states = ' data-on="' . esc_attr($state["on"]) . '" data-off="' . esc_attr($state["off"]) . '"';
        }

        $html .= '<div data-type="toggle" data-required="' . esc_attr($required) . '" class="hderp hd_input_toggle" id="' . esc_attr($field["id"]) . '" ' . $attributes . $native . '>';
        $html .= '<div class="hd_input_row">
		<label class="hd_label_input" data-type="toggle" data-id="' . esc_attr($field["id"]) . '" for="' . esc_attr($field["id"]) . '_input">
			<div class="hd_options_check">
				<input type="checkbox" role="switch" aria-checked="' . esc_attr($ariaChecked) . '" data-id="' . esc_attr($field["id"]) . '" class="hd_option hd_toggle_input" value="1" autocomplete="off" id="' . esc_attr($field["id"]) . '_input"' . $states . ' ' . $checked . '>
				<span class="hd_toggle"><span class="hd_aria_label">' . esc_html($text) . '</span></span>
			</div>
			<span class="hd_toggle_text">' . esc_html($text) . '</span>
		</label>
	</div>';
        $html .= '</div>';
        $html .= $this->get_description($field, true);
        return $html;
    }

    private function render_image_toggle(array $field): string
    {
        $value = $this->get_value($field);
        if (!is_array($value)) {
            $value = array();
        }
        $children = array();
        if (isset($field["children"]) && is_array($field["children"])) {
            $children = $field["children"];
        }
        $html = "";
        $html .= $this->get_label($field);
        $required = "";
        if ($field["required"]) {
            $required = "required";
        }
        $attributes = $this->get_attributes($field);
        $multiple = !empty($field["multiple"]);

        // the value of a sortable toggle is its own running order, so honour it
        if (!empty($field["sortable"])) {
            $children = $this->sort_image_toggle_children($children, $value);
        }

        $html .= '<div class="hd_image_toggle hderp" data-type = "image_toggle" data-required="' . esc_attr($required) . '"  data-multiple = "' . esc_attr($field["multiple"]) . '"  data-sortable = "' . esc_attr($field["sortable"]) . '" id = "' . esc_attr($field["id"]) . '" ' . $attributes . '>';

        // print toggles
        $html .= '<div class="hd_image_toggle_items">';
        foreach ($children as $toggle) {
            if (!is_array($toggle) || !isset($toggle["id"])) {
                continue;
            }
            $selected = "";
            $pressed = "false";
            if (in_array($toggle["id"], $value)) {
                $selected = "active";
                $pressed = "true";
            }
            $title = isset($toggle["title"]) ? $toggle["title"] : "";
            $image = isset($toggle["image"]) ? $toggle["image"] : "";

            /* translators: %s: the name of the item being selected */
            $selectLabel = sprintf(__('Select %s', 'hdfields'), $title);

            $html .= '<div class = "hd_image_toggle_item hd_kb ' . esc_attr($selected) . '" role="button" tabindex="0" aria-pressed="' . esc_attr($pressed) . '" data-id = "' . esc_attr($toggle["id"]) . '" title = "' . esc_attr($selectLabel) . '">';
            // NOTE: esc_attr, not esc_url, so relative image paths keep working
            // draggable false, or the browser drags the picture instead of the tile
            $html .= '<img src = "' . esc_attr($image) . '" alt = "' . esc_attr($title) . '" draggable = "false"/>';
            $html .= '</div>';
        }
        $html .= "</div>";

        // print toggle content
        foreach ($children as $toggle) {
            if (!is_array($toggle) || !isset($toggle["id"])) {
                continue;
            }
            $selected = "";
            if (in_array($toggle["id"], $value)) {
                $selected = "active";
            }
            $toggleChildren = array();
            if (isset($toggle["children"]) && is_array($toggle["children"])) {
                $toggleChildren = $toggle["children"];
            }
            $title = isset($toggle["title"]) ? $toggle["title"] : "";

            $html .= '<div class = "hd_image_toggle_content ' . esc_attr($selected) . '" data-id = "' . esc_attr($toggle["id"]) . '">';
            // with one tile open the tile itself says which panel this is, with
            // several of them open at once nothing does
            if ($multiple && $title !== "") {
                $html .= '<span class="hd_image_toggle_title">' . esc_html($title) . '</span>';
            }
            $html .= $this->render_fields($toggleChildren);
            $html .= '</div>';
        }
        $html .= '</div>';
        return $html;
    }

    /* Dragged order
    -- A sortable toggle saves its selected ids in whatever order the tiles
    -- were left in, so those tiles come back first, in that order. Everything
    -- that was never selected keeps its place behind them
    ------------------------------------------------------- */
    private function sort_image_toggle_children(array $children, array $value): array
    {
        $selected = array();
        $rest = array();
        foreach ($children as $child) {
            if (!is_array($child) || !isset($child["id"])) {
                continue;
            }
            $position = array_search($child["id"], $value);
            if ($position === false) {
                array_push($rest, $child);
                continue;
            }
            $selected[$position] = $child;
        }
        ksort($selected);
        return array_merge($selected, $rest);
    }

    private function render_colour(array $field): string
    {
        $value = $this->get_value($field);
        if (!is_string($value)) {
            $value = "";
        }
        $html = "";
        $html .= $this->get_label($field);
        $required = "";
        if ($field["required"]) {
            $required = "required";
        }
        $attributes = $this->get_attributes($field);
        $native = $this->get_input_attributes($field, array("readonly", "disabled"));
        if ($field["placeholder"] == "") {
            $field["placeholder"] = "#000000";
        }

        // only a real hex colour goes into the style attribute, anything else
        // could smuggle in extra CSS declarations
        $colour = ($value !== "") ? $value : $field["default"];
        $style = "";
        $picker = "#000000";
        if (is_string($colour) && preg_match('/^#([0-9a-fA-F]{3}|[0-9a-fA-F]{6})$/', $colour)) {
            $style = "background-color: " . $colour;
            $picker = $colour;
        }

        $html .= '<div class="hd_postfix">';
        $html .= '<input type="text" maxlength = "7" data-type="colour" data-required="' . esc_attr($required) . '" class="hderp hd_input hd_colour" id="' . esc_attr($field["id"]) . '" value="' . esc_attr($value) . '" placeholder="' .  esc_attr($field["placeholder"]) . '" ' . $attributes . $native . '>';
        // the swatch opens the browser's own picker, which needs no extra library
        $html .= '<div class="hd_fix hd_colour_select hd_kb" role="button" tabindex="0" title = "' . esc_attr__('Select Colour', 'hdfields') . '" data-id = "' . esc_attr($field["id"]) . '" style = "' .  esc_attr($style) . '">&nbsp;&nbsp;&#x270E;&nbsp;&nbsp;';
        $html .= '<input type="color" class="hd_colour_picker" tabindex="-1" aria-hidden="true" value="' . esc_attr($picker) . '">';
        $html .= '</div></div>';
        $html .= $this->get_description($field, true);
        return $html;
    }

    private function render_date(array $field): string
    {
        return $this->render_date_input($field, "date", "date");
    }

    private function render_time(array $field): string
    {
        return $this->render_date_input($field, "time", "time");
    }

    private function render_datetime(array $field): string
    {
        return $this->render_date_input($field, "datetime", "datetime-local");
    }

    private function render_date_input(array $field, string $type, string $inputType): string
    {
        $value = $this->get_value($field);
        $html = "";
        $html .= $this->get_label($field);
        $required = "";
        if ($field["required"]) {
            $required = "required";
        }
        $attributes = $this->get_attributes($field);
        $native = $this->get_input_attributes($field, array("min", "max", "step", "readonly", "disabled"));

        $input = '<input type="' . esc_attr($inputType) . '" data-type="' . esc_attr($type) . '" data-required="' . $required . '" ' . $attributes . $native . ' class="hderp hd_input" id="' . esc_attr($field["id"]) . '" value="' . esc_attr($value) . '" >';

        $html .= $this->get_fix($field, $input);
        $html .= $this->get_description($field, true);
        return $html;
    }

    private function render_image(array $field): string
    {
        $this->media = true;
        $value = $this->get_value($field);
        if (is_array($value)) {
            $value = "";
        }

        $html = "";
        $html .= $this->get_label($field);
        $required = "";
        if ($field["required"]) {
            $required = "required";
        }
        $attributes = $this->get_attributes($field);
        $accepts = isset($field["accepts"]) ? $field["accepts"] : "";

        $title = __('Set image', 'hdfields');
        $button = __('Set image', 'hdfields');
        $active = "";
        if ($value > 0) {
            $active = "active";
        }

        $content = esc_html__('upload image', 'hdfields');
        if ($value > 0) {
            $content = wp_get_attachment_image($value, "medium");
        }

        $html .= '<div data-title="' .  esc_attr($title) . '" data-button="' .  esc_attr($button) . '" data-multiple="no" data-accepts="' . esc_attr($accepts) . '" data-type="image" data-required="' . $required . '" class="hderp hd_image hd_kb" data-value="' .  esc_attr($value) . '" id="' . esc_attr($field["id"]) . '" role="button" tabindex="0" title="' . esc_attr__('upload image', 'hdfields') . '" ' . $attributes . '>' . $content . '</div>';
        $html .= '<span class="hd_image_remove hd_kb ' . esc_attr($active) . '" data-type="image" data-id="' . esc_attr($field["id"]) . '" onclick="_hd.images.remove(this)" role="button" tabindex="0">' . esc_html__('remove image', 'hdfields') . '</span>';
        $html .= $this->get_description($field, true);
        return $html;
    }

    private function render_gallery(array $field): string
    {
        $this->media = true;
        $value = $this->get_value($field);
        if (!is_array($value)) {
            $value = array();
        }
        $required = "";
        if ($field["required"]) {
            $required = "required";
        }
        $attributes = $this->get_attributes($field);
        $accepts = isset($field["accepts"]) ? $field["accepts"] : "";
        $max = isset($field["max"]) ? $field["max"] : "";

        $title = __('Set image', 'hdfields');
        $button = __('Set image', 'hdfields');

        $images = "";
        foreach ($value as $imageId) {
            if ($imageId > 0) {
                // draggable false, or the browser drags the picture instead of the thumbnail
                $thumbnail = wp_get_attachment_image($imageId, "thumbnail", false, array("draggable" => "false"));
                $images .= '<div class="hd_gallery_image hd_kb" data-type="gallery" onclick="_hd.images.remove(this)" data-value="' . esc_attr($imageId) . '" role="button" tabindex="0" title="' . esc_attr__('click to delete, drag and drop to reorder', 'hdfields') . '">' . $thumbnail . '</div>';
            }
        }
        $html = $this->get_label($field);
        $html .= '<div data-title="' .  esc_attr($title) . '" data-button="' .  esc_attr($button) . '" data-multiple="yes" data-accepts="' . esc_attr($accepts) . '" data-max="' . esc_attr($max) . '" data-type="gallery" data-required="' . $required . '" class="hderp hd_image hd_kb" id="' . esc_attr($field["id"]) . '" role="button" tabindex="0" title="' . esc_attr__('upload images', 'hdfields') . '" ' . $attributes . '>' . esc_html__('upload images', 'hdfields') . '</div>';
        $html .= '<div class = "hd_gallery_content">' . $images . '</div>';
        $html .= $this->get_description($field, true);
        return $html;
    }

    private function render_editor(array $field): string
    {
        $this->media = true;
        $value = $this->get_editor_value($field);
        $requiredClass = "";
        $required = "";
        if ($field["required"]) {
            $required = "required";
            $requiredClass = "hd_editor_required";
        }
        $attributes = $this->get_attributes($field);

        $html = "";
        $html .= $this->get_label($field);
        $media = false;
        if ($field["media"]) {
            $media = true;
        }
        ob_start();
        add_filter('user_can_richedit', '__return_true', 999999);
        // NOTE: no stripslashes. It was here to undo the one the sanitizer used
        // to run on the way in, and both have gone
        wp_editor($value, $field["id"], array('textarea_name' => $field["id"], 'editor_class' => "hderp hd_input hd_editor_input " . $requiredClass, 'media_buttons' => $media, 'textarea_rows' => 20, 'quicktags' => true, 'editor_height' => 240));
        // NOTE: the priority has to match the add_filter above or nothing is removed
        remove_filter('user_can_richedit', '__return_true', 999999);
        // wp_editor takes no arbitrary attributes, so they go on a wrapper
        $html .= '<div class = "hd_editor_wrapper" ' . $attributes . '>' . ob_get_clean() . '</div>';
        $html .= $this->get_description($field, true);
        return $html;
    }

    /* Editor value
    -- The sanitizer runs the hd_content chain, which includes wpautop, on read
    -- as well as on save. That markup should not be handed back to TinyMCE, so
    -- take the unfiltered value where we still have it
    -- NOTE: no return type, the stored value could be anything
    ------------------------------------------------------- */
    private function get_editor_value(array $field)
    {
        $id = isset($field["id"]) ? $field["id"] : "";
        if ($id !== "" && isset($this->field_values[$id]["value"]) && is_string($this->field_values[$id]["value"])) {
            return wp_kses_post($this->field_values[$id]["value"]);
        }
        return $this->get_value($field);
    }

    // NOTE: no return type, the host function decides what it returns
    private function render_action(array $field)
    {
        // NOTE: This should not be used to create new fields
        // and is more for one off custom content areas that might need dynamic values
        // from outside of HDFields
        $f = isset($field["action"]) ? $field["action"] : "";
        if ($f === "" || !function_exists($f)) {
            return "No function with name " . esc_html($f);
        }
        $field["value"] = $this->get_value($field);
        return $f($field);
    }

    private function render_hidden(array $field): string
    {
        $value = $this->get_value($field);
        $required = "";
        if ($field["required"]) {
            $required = "required";
        }
        $html = '<input type="hidden" disabled style = "display: none !important;" data-type="hidden" data-required="' . $required . '" class="hderp" id="' . esc_attr($field["id"]) . '" value="' . esc_attr($value) . '">';
        return $html;
    }

    private function render_youtube(array $field): string
    {
        // store value in 'default' component
        $value = $this->get_value($field);
        $id = $this->get_youtube_id($value);
        if ($id === "") {
            return "";
        }

        $src = 'https://www.youtube.com/embed/' . $id;
        $html = '<iframe width="560" height="315" src="' . esc_url($src) . '" title="' . esc_attr__('YouTube video player', 'hdfields') . '" frameborder="0" allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share" allowfullscreen></iframe>';
        return $html;
    }

    /* YouTube id
    -- Accepts a bare id or any of the URL forms someone is likely to paste.
    -- Anything that is not shaped like an id returns empty, so nothing
    -- unvalidated ever reaches the iframe src
    -- NOTE: no type hint on the value, the stored value could be anything
    ------------------------------------------------------- */
    private function get_youtube_id($value): string
    {
        if (!is_string($value) || $value === "") {
            return "";
        }
        $value = trim($value);
        if (preg_match('/^[A-Za-z0-9_-]{6,20}$/', $value)) {
            return $value;
        }

        $patterns = array(
            '/[?&]v=([A-Za-z0-9_-]{6,20})/',
            '#youtu\.be/([A-Za-z0-9_-]{6,20})#',
            '#/embed/([A-Za-z0-9_-]{6,20})#',
            '#/shorts/([A-Za-z0-9_-]{6,20})#',
            '#/live/([A-Za-z0-9_-]{6,20})#'
        );
        foreach ($patterns as $pattern) {
            $matches = array();
            if (preg_match($pattern, $value, $matches)) {
                return $matches[1];
            }
        }
        return "";
    }

    private function render_search_list(array $field): string
    {
        $value = $this->get_value($field);
        $options = $this->get_options($field);
        $html = "";
        $html .= $this->get_label($field);
        $required = "";
        if ($field["required"]) {
            $required = "required";
        }
        $attributes = $this->get_attributes($field);
        $max = isset($field["max"]) ? $field["max"] : "";

        $html .= '<div class = "hd_search_list" id = "' . esc_attr($field["id"]) . '_wrapper">';
        $html .= '<input type="text" autocapitalize = "none" spellcheck = "false" autocomplete = "off" role = "combobox" aria-expanded = "false" aria-autocomplete = "list" data-required="' . $required . '" class="hd_input" id="' . esc_attr($field["id"]) . '_input" placeholder = "' . esc_attr($field["placeholder"]) . '" data-list = "' . esc_attr(json_encode($options)) . '" ' . $attributes . '>';
        $html .= '<div class = "hd_search_list_open" role = "listbox">' . esc_html__('Enter 3 or more characters', 'hdfields') . '</div>';
        $html .= '<div class = "hderp hd_search_list_wrapper" id = "' . esc_attr($field["id"]) . '" data-type = "search_list" data-max = "' . esc_attr($max) . '">';
        if (is_array($value)) {
            foreach ($value as $item) {
                $html .= '<span onclick="_hd.search_list.remove(this)" class="hd_search_list_item hd_kb" role="button" tabindex="0" data-value="' . esc_attr($item) . '">' . esc_html($this->get_search_list_label($item, $options)) . '</span>';
            }
        }
        $html .= '</div></div>';
        $html .= $this->get_description($field, true);
        return $html;
    }

    /* Search list label
    -- The field's own options are the source of truth. get_the_title() is only
    -- a fallback, so a list of anything other than posts still shows labels
    -- NOTE: no type hint on the value, an option value can be a string or an int
    ------------------------------------------------------- */
    private function get_search_list_label($value, array $options): string
    {
        foreach ($options as $option) {
            if (isset($option["value"]) && (string) $option["value"] === (string) $value) {
                return (string) $option["label"];
            }
        }
        if (is_numeric($value)) {
            return (string) get_the_title((int) $value);
        }
        return (string) $value;
    }

    /* Repeater
    -- Rows are rendered with their child ids namespaced as parent__index__child,
    -- so get_value() and the flat hderp scan in script.js both keep working.
    -- The template row carries __INDEX__, which script.js swaps for the new index
    ------------------------------------------------------- */
    private function render_repeater(array $field): string
    {
        $value = $this->get_value($field);
        if (!is_array($value)) {
            $value = array();
        }
        $children = array();
        if (isset($field["children"]) && is_array($field["children"])) {
            $children = $field["children"];
        }
        $children = $this->get_repeater_children($field["id"], $children);

        $html = "";
        $html .= $this->get_label($field);
        $required = "";
        if ($field["required"]) {
            $required = "required";
        }
        $attributes = $this->get_attributes($field);
        // min and max are row counts, not input constraints, so they stay data attributes
        $min = isset($field["min"]) ? $field["min"] : "";
        $max = isset($field["max"]) ? $field["max"] : "";

        // rows collapse to a single title line unless the field asks to start open
        $label_field = $this->get_repeater_label_field($field, $children);
        $collapsed = empty($field["expanded"]);

        $html .= '<div class="hderp hd_repeater" data-type="repeater" data-required="' . esc_attr($required) . '" data-min="' . esc_attr($min) . '" data-max="' . esc_attr($max) . '" data-label-field="' . esc_attr($label_field) . '" ' . $attributes . ' id="' . esc_attr($field["id"]) . '">';

        $html .= '<div class="hd_repeater_rows">';
        $i = 0;
        foreach ($value as $row) {
            if (!is_array($row)) {
                continue;
            }
            $html .= $this->render_repeater_row($field["id"], $children, (string) $i, $row, $label_field, $collapsed, $i + 1);
            $i++;
        }
        $html .= '</div>';

        // a row the user just asked for opens, whatever the saved rows are doing
        $html .= '<template class="hd_repeater_template">' . $this->render_repeater_row($field["id"], $children, "__INDEX__", array(), $label_field, false, 0) . '</template>';
        $html .= '<button type="button" class="hd_repeater_add">' . esc_html__('Add row', 'hdfields') . '</button>';
        $html .= '</div>';
        $html .= $this->get_description($field, true);
        return $html;
    }

    // a repeater cannot hold another repeater, and TinyMCE cannot be cloned out of a template
    private function get_repeater_children(string $id, array $children): array
    {
        $unsupported = array("repeater", "editor");
        $clean = array();
        foreach ($children as $child) {
            if (!is_array($child) || !isset($child["type"]) || !isset($child["id"])) {
                _hd_sanitize::log('repeater ' . $id . ' has a child with no id or no type');
                continue;
            }
            if (in_array($child["type"], $unsupported, true)) {
                _hd_sanitize::log('repeater ' . $id . ' cannot contain a ' . $child["type"] . ' field');
                continue;
            }
            array_push($clean, $child);
        }
        return $clean;
    }

    /* Which child titles a closed row
    -- row_label names one of the repeater's own children. Without it there is
    -- nothing to tell one closed row from another, so the first text field
    -- stands in rather than leaving a column of identical "Row 1, Row 2" lines
    ------------------------------------------------------- */
    private function get_repeater_label_field(array $field, array $children): string
    {
        $named = isset($field["row_label"]) ? (string) $field["row_label"] : "";
        $textTypes = array("text", "email", "website", "tel", "select", "date");
        $firstText = "";

        foreach ($children as $child) {
            if ($named !== "" && $child["id"] === $named) {
                return $named;
            }
            if ($firstText === "" && in_array($child["type"], $textTypes, true)) {
                $firstText = $child["id"];
            }
        }

        if ($named !== "") {
            _hd_sanitize::log('repeater ' . $field["id"] . ' has row_label ' . $named . ', which is not one of its children');
        }
        return $firstText;
    }

    // NOTE: no type hint on $row values, a child value can be a scalar or an array
    private function get_repeater_row_title(array $row, string $label_field, int $number): string
    {
        if ($label_field !== "" && isset($row[$label_field])) {
            $value = $row[$label_field];
            if (is_array($value)) {
                $value = implode(", ", array_filter($value, 'is_scalar'));
            }
            if (is_scalar($value) && trim((string) $value) !== "") {
                return trim((string) $value);
            }
        }
        if ($number < 1) {
            return ""; // the template row, script.js numbers it once it is placed
        }
        /* translators: %d: position of the row in the list */
        return sprintf(__('Row %d', 'hdfields'), $number);
    }

    private function render_repeater_row(string $id, array $children, string $index, array $row, string $label_field = "", bool $collapsed = true, int $number = 0): string
    {
        $fields = array();
        foreach ($children as $child) {
            $childId = $child["id"];
            $child["id"] = $id . "__" . $index . "__" . $childId;
            $child["hasParent"] = true;
            // get_value() reads the overlay first, so this row's value wins
            $this->value_overlay[$child["id"]] = isset($row[$childId]) ? $row[$childId] : null;
            array_push($fields, $child);
        }

        $class = "hd_repeater_row";
        $expanded = "true";
        if ($collapsed) {
            $class .= " hd_repeater_row_collapsed";
            $expanded = "false";
        }
        // one underscore, so it cannot collide with a child called "fields",
        // which would be namespaced with two
        $panel = $id . "__" . $index . "_fields";
        $toggleLabel = esc_attr__('Show or hide this row', 'hdfields');

        $html = '<div class="' . esc_attr($class) . '" data-index="' . esc_attr($index) . '">';
        $html .= '<div class="hd_repeater_row_header">';
        // aria-hidden, because dragging is a mouse gesture with no keyboard equivalent
        $html .= '<span class="hd_repeater_handle" title="' . esc_attr__('Drag to reorder', 'hdfields') . '" aria-hidden="true"></span>';
        $html .= '<button type="button" class="hd_repeater_toggle" aria-expanded="' . $expanded . '" aria-controls="' . esc_attr($panel) . '" title="' . $toggleLabel . '" aria-label="' . $toggleLabel . '"></button>';
        $html .= '<span class="hd_repeater_row_title">' . esc_html($this->get_repeater_row_title($row, $label_field, $number)) . '</span>';
        $html .= '<button type="button" class="hd_repeater_remove" title="' . esc_attr__('Remove row', 'hdfields') . '" aria-label="' . esc_attr__('Remove row', 'hdfields') . '">&times;</button>';
        $html .= '</div>';
        $html .= '<div class="hd_repeater_row_fields" id="' . esc_attr($panel) . '">' . $this->render_fields($fields) . '</div>';
        $html .= '</div>';
        return $html;
    }
}
