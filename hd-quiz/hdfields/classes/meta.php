<?php

namespace hdquiz;

/* Meta
-- Renders an HDFields form as a post metabox or on a term edit screen, and
-- saves what comes back as a single meta value
------------------------------------------------------- */

class _hd_meta
{
    // where a refused save leaves its messages, suffixed with the user id
    const NOTICE_TRANSIENT = "hd_meta_notice_";

    // ids the post and term edit screens already use. Values are collected from
    // inside the box, so a clash cannot break the save, but conditional logic
    // falls back to document.getElementById() and would find the wrong element
    const RESERVED_IDS = array(
        "title",
        "content",
        "excerpt",
        "slug",
        "status",
        "author",
        "password",
        "post_name",
        "post_author",
        "menu_order",
        "name",
        "description",
        "parent_id",
        "comment_status",
        "ping_status",
        "submit" // this one also shadows form.submit(), so it is worse than the rest
    );

    private static $boxes = array(); // every registered box, keyed by id
    private static $hooked = false; // the shared hooks are attached once

    /* Register a box
    -- Call on or before init, so the term hooks are in place before the term
    -- screens run. Returns false when the registration is unusable
    ------------------------------------------------------- */
    public static function add(array $box): bool
    {
        $defaults = array(
            "id" => "",                 // required, and the prefix for every name this box emits
            "title" => "",              // the metabox heading
            "fields" => array(),        // a definition, or a callable returning one
            "meta_key" => "",           // defaults to the id
            "post_types" => array(),    // an array of post types, or a callable returning one
            "taxonomies" => array(),    // an array of taxonomies, or a callable returning one
            "tabs" => "",               // "", "vertical" or "horizontal"
            "context" => "normal",      // add_meta_box context
            "priority" => "default",    // add_meta_box priority
            "capability" => ""          // defaults to edit_post or edit_term on the object
        );
        $box = array_merge($defaults, $box);

        $box["id"] = sanitize_key($box["id"]);
        if ($box["id"] === "") {
            _hd_sanitize::log('a meta box was registered with no id, so it was skipped');
            return false;
        }
        if (isset(self::$boxes[$box["id"]])) {
            _hd_sanitize::log('meta box ' . $box["id"] . ' is already registered, the last one wins');
        }
        if ($box["meta_key"] === "") {
            $box["meta_key"] = $box["id"];
        }
        if (!is_string($box["tabs"])) {
            $box["tabs"] = "";
        }

        self::$boxes[$box["id"]] = $box;
        self::attach();

        // registered late, so the hook the term screens need has already run.
        // add_action replaces rather than duplicates, so this is safe to repeat
        if (did_action('admin_init')) {
            self::add_term_hooks();
        }
        return true;
    }

    /* Shared hooks
    -- Attached once, however many boxes are registered. Each callback walks the
    -- registry itself, which keeps every callback a named static method
    ------------------------------------------------------- */
    private static function attach(): void
    {
        if (self::$hooked) {
            return;
        }
        self::$hooked = true;

        add_action('add_meta_boxes', array(__CLASS__, 'add_meta_boxes'));
        add_action('save_post', array(__CLASS__, 'save_post'), 10, 1);
        add_action('edited_term', array(__CLASS__, 'save_term'), 10, 3);
        add_action('admin_init', array(__CLASS__, 'add_term_hooks'));
        add_action('admin_enqueue_scripts', array(__CLASS__, 'enqueue_assets'));
        add_action('admin_notices', array(__CLASS__, 'print_notices'));
    }

    /* Box lookup
    -- NOTE: no return type, this hands back a box array or null
    ------------------------------------------------------- */
    private static function get_box(string $id)
    {
        $id = sanitize_key($id);
        if (!isset(self::$boxes[$id])) {
            return null;
        }
        return self::$boxes[$id];
    }

    // an option that accepts either a value or a callable returning one
    private static function resolve(array $box, string $key): array
    {
        $value = isset($box[$key]) ? $box[$key] : array();
        if (!is_array($value) && is_callable($value)) {
            $value = call_user_func($value, $box);
        }
        if (!is_array($value)) {
            return array();
        }
        return $value;
    }

    private static function get_fields(array $box): array
    {
        return self::resolve($box, "fields");
    }

    // whether this user may edit the object behind the box
    private static function can_edit(array $box, string $type, int $id): bool
    {
        if ($box["capability"] !== "") {
            return current_user_can($box["capability"], $id);
        }
        if ($type === "term") {
            return current_user_can('edit_term', $id);
        }
        return current_user_can('edit_post', $id);
    }


    /* Assets
    -- Enqueued from admin_enqueue_scripts rather than from the render callback,
    -- which runs after the stylesheet would normally have printed
    ------------------------------------------------------- */
    public static function enqueue_assets(): void
    {
        if (!function_exists('get_current_screen')) {
            return;
        }
        $screen = get_current_screen();
        if (!is_object($screen)) {
            return;
        }

        $needed = false;
        foreach (self::$boxes as $box) {
            if ($screen->base === "post" && in_array($screen->post_type, self::resolve($box, "post_types"), true)) {
                $needed = true;
                break;
            }
            if (($screen->base === "term" || $screen->base === "edit-tags") && in_array($screen->taxonomy, self::resolve($box, "taxonomies"), true)) {
                $needed = true;
                break;
            }
        }

        if ($needed) {
            _hd_fields::enqueue();
        }
    }


    /* Post metaboxes
    ------------------------------------------------------- */
    public static function add_meta_boxes(): void
    {
        foreach (self::$boxes as $box) {
            $postTypes = self::resolve($box, "post_types");
            if (empty($postTypes)) {
                continue;
            }
            add_meta_box(
                $box["id"],
                $box["title"],
                array(__CLASS__, 'render_meta_box'),
                $postTypes,
                $box["context"],
                $box["priority"],
                array("hd_box" => $box["id"])
            );
        }
    }

    public static function render_meta_box(\WP_Post $post, array $metabox): void
    {
        $id = "";
        if (isset($metabox["args"]["hd_box"])) {
            $id = (string) $metabox["args"]["hd_box"];
        }
        $box = self::get_box($id);
        if ($box === null) {
            return;
        }
        // WordPress has already gated the screen on edit_post, this is for a
        // box that asked for a capability of its own
        if (!self::can_edit($box, "post", $post->ID)) {
            return;
        }

        $values = get_post_meta($post->ID, $box["meta_key"], true);
        // NOTE: not escaped, render() escapes every value it prints and the
        // components that carry markup go through wp_kses
        echo self::render($box, is_array($values) ? $values : array()); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
    }


    /* Term fields
    -- {$taxonomy}_edit_form_fields is per taxonomy, so the hooks are attached
    -- on admin_init, once the taxonomies themselves are registered
    ------------------------------------------------------- */
    public static function add_term_hooks(): void
    {
        $taxonomies = array();
        foreach (self::$boxes as $box) {
            foreach (self::resolve($box, "taxonomies") as $taxonomy) {
                if (!is_string($taxonomy) || in_array($taxonomy, $taxonomies, true)) {
                    continue;
                }
                array_push($taxonomies, $taxonomy);
            }
        }

        foreach ($taxonomies as $taxonomy) {
            add_action($taxonomy . '_edit_form_fields', array(__CLASS__, 'render_term_fields'), 10, 2);
        }
    }

    public static function render_term_fields(\WP_Term $term, string $taxonomy): void
    {
        foreach (self::$boxes as $box) {
            if (!in_array($taxonomy, self::resolve($box, "taxonomies"), true)) {
                continue;
            }
            if (!self::can_edit($box, "term", $term->term_id)) {
                continue;
            }

            $values = get_term_meta($term->term_id, $box["meta_key"], true);

            // the term screen is a form-table, so the form needs a row of its own
            echo '<tr class="form-field hd_meta_field">';
            echo '<td colspan="2">';
            if ($box["title"] !== "") {
                echo '<h2 class="hd_meta_title">' . esc_html($box["title"]) . '</h2>';
            }
            // NOTE: not escaped, render() escapes every value it prints and the
            // components that carry markup go through wp_kses
            echo self::render($box, is_array($values) ? $values : array()); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
            echo '</td></tr>';
        }
    }


    /* Render
    -- The fields, the hidden input script.js writes the collected values into,
    -- and the nonce. All three have to be inside the posted form
    ------------------------------------------------------- */
    private static function render(array $box, array $values): string
    {
        $fields = self::get_fields($box);
        if (empty($fields)) {
            _hd_sanitize::log('meta box ' . $box["id"] . ' has no fields to render');
            return "";
        }
        self::check_field_ids($fields, $box["id"]);

        $form = new _hd_fields($fields, $values, $box["tabs"]);

        // display(false) because enqueue_assets() has already added the assets,
        // on a hook early enough for the stylesheet to print in the head
        $html = '<div class="hd_main hd_meta" id="hd_meta_' . esc_attr($box["id"]) . '" data-hd-meta="' . esc_attr($box["id"]) . '">';
        $html .= $form->display(false);
        $html .= '<input type="hidden" name="hd_meta_value_' . esc_attr($box["id"]) . '" id="hd_meta_value_' . esc_attr($box["id"]) . '" value="">';

        ob_start();
        wp_nonce_field('hd_meta_' . $box["id"], 'hd_meta_nonce_' . $box["id"]);
        $html .= ob_get_clean();

        $html .= '</div>';
        return $html;
    }

    /* Field id collisions
    -- Values are collected from inside the box, so a clash never breaks the
    -- save. Conditional logic is what suffers: a rule naming another field
    -- falls back to document.getElementById(), which finds the edit screen's
    -- own element first. Only walked with WP_DEBUG on, since nothing else reads it
    ------------------------------------------------------- */
    private static function check_field_ids(array $fields, string $boxId): void
    {
        if (!defined('WP_DEBUG') || !WP_DEBUG) {
            return;
        }
        foreach ($fields as $field) {
            if (!is_array($field)) {
                continue;
            }
            if (isset($field["id"]) && in_array($field["id"], self::RESERVED_IDS, true)) {
                _hd_sanitize::log('meta box ' . $boxId . ' has a field with the id ' . $field["id"] . ', which the edit screen already uses. Conditional logic naming it will read the wrong element');
            }
            if (isset($field["children"]) && is_array($field["children"])) {
                self::check_field_ids($field["children"], $boxId);
            }
        }
    }


    /* Saving
    ------------------------------------------------------- */
    public static function save_post(int $post_id): void
    {
        if (wp_is_post_autosave($post_id) || wp_is_post_revision($post_id)) {
            return;
        }
        if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
            return;
        }

        foreach (self::$boxes as $box) {
            if (empty(self::resolve($box, "post_types"))) {
                continue;
            }
            $values = self::get_submitted_values($box, "post", $post_id);
            if ($values === null) {
                continue;
            }
            update_post_meta($post_id, $box["meta_key"], $values);
        }
    }

    // NOTE: edited_term carries the taxonomy, so one hook covers every term box
    public static function save_term(int $term_id, int $tt_id, string $taxonomy): void
    {
        foreach (self::$boxes as $box) {
            if (!in_array($taxonomy, self::resolve($box, "taxonomies"), true)) {
                continue;
            }
            $values = self::get_submitted_values($box, "term", $term_id);
            if ($values === null) {
                continue;
            }
            update_term_meta($term_id, $box["meta_key"], $values);
        }
    }

    /* What was posted
    -- Everything that can stop a save lives here, in the order it has to run.
    -- NOTE: no return type, null means "do not write anything", which is not
    -- the same as an empty array
    ------------------------------------------------------- */
    private static function get_submitted_values(array $box, string $type, int $id)
    {
        $key = 'hd_meta_value_' . $box["id"];

        // the block editor saves the post over REST before it posts the meta
        // boxes, and quick edit never posts them at all. Neither carries this
        // input, and neither should clear what is already stored
        if (!isset($_POST[$key])) {
            return null;
        }
        if (!is_string($_POST[$key]) || $_POST[$key] === "") {
            _hd_sanitize::log('meta box ' . $box["id"] . ' was posted with no collected values, so nothing was saved. Check the browser console for a script error');
            return null;
        }

        $nonce = 'hd_meta_nonce_' . $box["id"];
        if (!isset($_POST[$nonce]) || !wp_verify_nonce(sanitize_key(wp_unslash($_POST[$nonce])), 'hd_meta_' . $box["id"])) {
            _hd_sanitize::log('meta box ' . $box["id"] . ' failed its nonce check, so nothing was saved');
            return null;
        }

        if (!self::can_edit($box, $type, $id)) {
            _hd_sanitize::log('meta box ' . $box["id"] . ' was posted by a user who cannot edit this ' . $type . ', so nothing was saved');
            return null;
        }

        // NOTE: raw JSON, so it is unslashed and decoded rather than sanitized
        // here. Every value inside it goes through its field's own sanitizer below
        $data = json_decode(wp_unslash($_POST[$key]), true); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
        if (!is_array($data)) {
            _hd_sanitize::log('meta box ' . $box["id"] . ' was posted with values that are not readable JSON, so nothing was saved');
            return null;
        }

        $fields = self::get_fields($box);
        $form = new _hd_fields($fields, $data, $box["tabs"]);

        $errors = self::drop_hidden_errors($form->validate(), $data, $fields);
        if (!empty($errors)) {
            self::add_notice($box, $errors);
            return null;
        }

        $stored = ($type === "term") ? get_term_meta($id, $box["meta_key"], true) : get_post_meta($id, $box["meta_key"], true);
        return self::keep_passwords($form->get_values(true), $fields, is_array($stored) ? $stored : array());
    }

    /* Conditionally hidden fields
    -- validate() does not evaluate conditional logic, so a required field that
    -- a rule has hidden would be reported and the whole box refused. The browser
    -- says which fields were out of sight when it collected, and that is honoured
    -- only for fields that actually declare conditions, so a scripted post can
    -- never claim its way past a required field that has none
    -- NOTE: public, any host collecting through script.js posts the same hidden
    -- flag and needs the same treatment. HDForms calls it from its submit handler
    ------------------------------------------------------- */
    public static function drop_hidden_errors(array $errors, array $data, array $fields): array
    {
        if (empty($errors)) {
            return $errors;
        }
        $conditional = self::get_conditional_ids($fields);

        foreach (array_keys($errors) as $id) {
            if (!in_array($id, $conditional, true)) {
                continue;
            }
            if (isset($data[$id]["hidden"]) && $data[$id]["hidden"] === true) {
                unset($errors[$id]);
            }
        }
        return $errors;
    }

    // the ids of every field carrying at least one condition
    public static function get_conditional_ids(array $fields, array $found = array()): array
    {
        foreach ($fields as $field) {
            if (!is_array($field)) {
                continue;
            }
            if (isset($field["id"]) && !empty($field["conditions"]) && is_array($field["conditions"])) {
                array_push($found, $field["id"]);
            }
            if (isset($field["children"]) && is_array($field["children"])) {
                $found = self::get_conditional_ids($field["children"], $found);
            }
        }
        return $found;
    }

    /* Unchanged passwords
    -- A password field is never rendered with its value in it, so an empty
    -- submit means "unchanged" rather than "cleared". Everything else is stored
    -- exactly as it was collected
    ------------------------------------------------------- */
    private static function keep_passwords(array $values, array $fields, array $stored): array
    {
        foreach ($fields as $field) {
            if (!is_array($field)) {
                continue;
            }
            if (isset($field["children"]) && is_array($field["children"])) {
                $values = self::keep_passwords($values, $field["children"], $stored);
            }
            if (!isset($field["id"]) || !isset($field["type"]) || $field["type"] !== "password") {
                continue;
            }
            $id = $field["id"];
            if (isset($values[$id]) && $values[$id] === "" && isset($stored[$id]) && $stored[$id] !== "") {
                $values[$id] = $stored[$id];
            }
        }
        return $values;
    }


    /* Notices
    -- A refused save reloads the screen in the classic editor and on a term, so
    -- the reason is left in a transient for the next page load. The block
    -- editor renders the meta box response out of sight, which is why
    -- script.js raises its own notice there
    ------------------------------------------------------- */
    private static function add_notice(array $box, array $errors): void
    {
        $userId = get_current_user_id();
        if ($userId === 0) {
            return;
        }

        $notices = get_transient(self::NOTICE_TRANSIENT . $userId);
        if (!is_array($notices)) {
            $notices = array();
        }

        $title = ($box["title"] !== "") ? $box["title"] : $box["id"];
        /* translators: 1: the meta box title, 2: a comma separated list of reasons */
        $notices[$box["id"]] = sprintf(__('%1$s was not saved: %2$s', 'hdfields'), $title, implode(', ', $errors));

        set_transient(self::NOTICE_TRANSIENT . $userId, $notices, 60);
    }

    public static function print_notices(): void
    {
        $userId = get_current_user_id();
        if ($userId === 0) {
            return;
        }
        $notices = get_transient(self::NOTICE_TRANSIENT . $userId);
        if (!is_array($notices) || empty($notices)) {
            return;
        }
        delete_transient(self::NOTICE_TRANSIENT . $userId);

        foreach ($notices as $notice) {
            echo '<div class="notice notice-error"><p>' . esc_html($notice) . '</p></div>';
        }
    }


    /* Reading values
    -- So a host does not have to remember which meta key a box writes to
    -- NOTE: no return type, this hands back the whole array or one value
    ------------------------------------------------------- */
    public static function get(int $post_id, string $box_id, string $field = "")
    {
        $key = self::get_meta_key($box_id);
        if ($key === "") {
            // an empty key asks get_post_meta for every meta on the post
            return self::read(array(), $field);
        }
        return self::read(get_post_meta($post_id, $key, true), $field);
    }

    public static function get_term(int $term_id, string $box_id, string $field = "")
    {
        $key = self::get_meta_key($box_id);
        if ($key === "") {
            return self::read(array(), $field);
        }
        return self::read(get_term_meta($term_id, $key, true), $field);
    }

    private static function get_meta_key(string $box_id): string
    {
        $box = self::get_box($box_id);
        if ($box === null) {
            _hd_sanitize::log('no meta box registered with the id ' . $box_id);
            return "";
        }
        return $box["meta_key"];
    }

    // NOTE: no type hints, a stored value can be anything and so can one field of it
    private static function read($values, string $field)
    {
        if (!is_array($values)) {
            $values = array();
        }
        if ($field === "") {
            return $values;
        }
        if (!isset($values[$field])) {
            return "";
        }
        return $values[$field];
    }
}
