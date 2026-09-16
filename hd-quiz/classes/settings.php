<?php

class _hdq_settings
{
	public $data = array(); // product data
	public $fields = array();

	function __construct($flat = false)
	{
		$this->fields();
		$this->get($flat);
	}

	private function fields()
	{

		$ssv_addon = "";
		if (function_exists("hdq_a_ssv_submit")) {
			$ssv_addon = "<br/><strong>NOTE:</strong> You have the SSV Addon installed. Please deactivate that addon before enabling this to avoid conflicts.";
		}

		// shown only when social sharing is on. A toggle reports a boolean, and
		// _hd.conditions.equals resolves that against "1"
		$social = '"conditions": [{ "field": "allow_social_media", "operator": "==", "value": "1" }]';

		$fields = '[
	{
		"label": "' . esc_attr(trim(__("General", "hd-quiz"))) . '",
		"id": "General",
		"children": [
			{
				"id": "i_love_hd_quiz",
				"label": "I ❤️ HD Quiz",
				"placeholder": { "on": "Showing the credit link", "off": "Hidden" },
				"default": false,
				"description": "Enable this to show your appreciation for the work I\'ve put into HD Quiz. This will add a small, subtle link to your quiz results letting users know that your quizzes were built using HD Quiz.",
				"type": "toggle"
			},
			{"heading_type": "H3", "heading_content": "Social Media", "type": "heading" },
			{
				"column_type": "1-1",
				"type": "column",
				"children": [
					{
						"id": "allow_social_media",
						"label": "Allow social media sharing",
						"placeholder": { "on": "Enabled", "off": "Disabled" },
						"default": true,
						"description": "Disable this to remove the social media icons on share functionality from quiz results",
						"type": "toggle"
					},
					{
						"id": "enhanced_facebook",
						"label": "Enable enhanced Facebook sharing",
						"placeholder": { "on": "Enabled", "off": "Disabled" },
						"default": true,
						"description": "Enable this to create a dedicated share page just for Facebook. This feature will not work for all users. Disabled if you have issues.",
						"type": "toggle",
						' . $social . '
					},
					{
						"id": "twitter_handle",
						"label": "Twitter/X handle",
						"default": "",
						"placeholder": "yourhandle",
						"tooltip": "The sent tweet will mention your handle",
						"prefix": "@",
						"maxlength": 15,
						"pattern": "[A-Za-z0-9_]{1,15}",
						"type": "text",
						' . $social . '
					}
				]
			},
			{
				"column_type": "1-1",
				"type": "column",
				"children": [
					{
						"id": "share_text",
						"label": "Share text [general / scored]",
						"default": "I scored %score% on the %quiz% quiz. Can you beat me?",
						"description": "You can use custom variables here to add dynamic content. <code>%quiz%</code> will display the quiz name, and <code>%score%</code> will display the user\'s score as a fraction.",
						"tooltip": "This is the text that will appear when a user share\'s their quiz",
						"type": "text",
						' . $social . '
					},
					{
						"id": "share_text_personality",
						"label": "Share text [personality]",
						"default": "I got %score% on the %quiz% quiz.",
						"description": "You can use custom variables here to add dynamic content. <code>%quiz%</code> will display the quiz name, and <code>%score%</code> will display the outcome title. <code>%percent%</code> will display how strongly the user matched that outcome, and requires the quiz setting \\"Show result breakdown\\" to be enabled.",
						"tooltip": "This is the text that will appear when a user share\'s their quiz",
						"type": "text",
						' . $social . '
					}
				]
			},
			{ "type": "divider" },
			{ "heading_type": "H3", "heading_content": "Other Options", "type": "heading" },
			{
				"column_type": "1-1",
				"type": "column",
				"children": [
					{
						"id": "allow_authors_access",
						"label": "Allow authors access to create quizzes",
						"placeholder": { "on": "Enabled", "off": "Disabled" },
						"default": false,
						"tooltip": "Authors can only edit their own quizzes. Enabling this also grants the Editor role access to edit all quizzes.",
						"description": "By default, only Admins can add or edit questions. Enabling this will allow Authors to create quizzes as well.",
						"type": "toggle"
					},
					{
						"id": "enable_percent_results",
						"label": "Show results as percentage",
						"placeholder": { "on": "Enabled", "off": "Disabled" },
						"default": true,
						"description": "Disable if you want to hide the percentage score in the results, and only show the score as a fraction.",
						"type": "toggle"
					},
					{
						"id": "replace_the_content_filter",
						"label": "Replace <code>the_content</code> filter for quizzes",
						"placeholder": { "on": "Enabled", "off": "Disabled" },
						"default": true,
						"description": "HD Quiz uses a custom version of <code>the_content</code> filter to print content to the page (extra text, and result text). This is to prevent other plugins from automatically adding their own code to quizzes. You can disable this if you want to allow other plugins to add their content again.",
						"type": "toggle"
					},
					{
						"id": "secure_mode",
						"label": "Enable secure mode",
						"placeholder": { "on": "Enabled", "off": "Disabled" },
						"default": false,
						"tooltip": "This is for scored/general quizzes only, and may not have full compatibility with all features.",
						"description": "Enable this if you want to make \"cheating\" significantly harder. This feature uses your server to validate answers, which is slower, but more secure. ' . $ssv_addon . '<small>If you are using HD Quiz for just fun little quizzes, it is not recommended to enable this</small>",
						"type": "toggle"
					}
				]
			},
			{
				"id": "adset_code",
				"label": "Adset Code",
				"default": "",
				"placeholder": "You can paste your ad code here",
				"description": "<p><strong>DO NOT USE</strong> if you are already displaying auto ads on your site. HD Quiz will place the ad code after every 5th question, but how the ad appears is entirely based on the ads and ad networks themselves. Some ads do not play nice with pagination. This is because they do not like loading on the page hidden.</p>",
				"language": "html",
				"type": "textarea_code"
			}
		]
	},
	{
		"label": "' . esc_attr(trim(__("Translations", "hd-quiz"))) . '",
		"id": "Translations",
		"children": [
			{
				"column_type": "1-1",
				"type": "column",
				"children": [
					{ "id": "translate_finish", "label": "Rename \"Finish\" Button", "default": "' . esc_attr(trim(__("Finish", "hd-quiz"))) . '", "type": "text" },
					{ "id": "translate_next", "label": "Rename \"Next\" Button", "default": "' . esc_attr(trim(__("Next", "hd-quiz"))) . '", "type": "text" },
					{ "id": "translate_previous", "label": "Rename \"Previous\" Button", "default": "' . esc_attr(trim(__("Previous", "hd-quiz"))) . '", "type": "text" },
					{ "id": "translate_results", "label": "Rename \"Results\" text", "default": "' . esc_attr(trim(__("Results", "hd-quiz"))) . '", "type": "text" },
					{
						"id": "translate_quiz_start",
						"label": "Rename \"QUIZ START\" text",
						"default": "' . esc_attr(trim(__("QUIZ START", "hd-quiz"))) . '",
						"tooltip": "Used if you are using a timer feature, or for direct links to the quiz on category/search pages",
						"type": "text"
					},
					{
						"id": "translate_enter_answer_here",
						"label": "Rename \"enter answer here\" text",
						"default": "' . esc_attr(trim(__("enter answer here", "hd-quiz"))) . '",
						"description": "This text appears as a placeholder for the \"Text Based Answers\" question type",
						"type": "text"
					},
					{
						"id": "translate_select_all_that_apply",
						"label": "Rename \"Select all that apply:\" text",
						"default": "' . esc_attr(trim(__("Select all that apply:", "hd-quiz"))) . '",
						"description": "This text appears as a placeholder for the \"Select All That Apply\" question type",
						"type": "text"
					},
					{
						"id": "translate_submit",
						"label": "Rename \"Submit\" button text",
						"default": "' . esc_attr(trim(__("Submit", "hd-quiz"))) . '",
						"description": "This button appears with the \"Select all that apply\" question type when either \"Immediately mark answer as correct or incorrect\" is enabled, or Timer per question is enabled.",
						"type": "text"
					}
				]
			}
		]
	}
]
';
		$data = json_decode($fields, true);
		if ($data === null) {
			// a translated default or description carrying a stray escape would
			// otherwise blank the entire settings screen
			$data = json_decode('[{"label": "Error", "id": "Error", "children": [{"type": "content", "content": "There was an issue decoding the JSON string for the settings fields."}]}]', true);
		}

		$fields = array();
		foreach ($data as $k => $tab) {
			$fields[$tab["id"]] = $tab;
		}

		$fields = apply_filters("hdq_add_settings_field", $fields);
		$this->fields = $fields;
	}

	private function get($flat)
	{
		$data = get_option("hdq_settings", array());
		$data = $this->mapOld($data);
		$fields = new hdquiz\_hd_fields($this->fields, $data);
		$data = $fields->get_values($flat);
		if ($flat) {
			$data = hdq_toggles_to_yes($data, $this->fields);
		}
		$this->data = $data;
	}

	private function mapOld($data)
	{
		$data_clean = array();
		if (!isset($data["hd_qu_fb"])) {
			return $data;
		}

		$map = array(
			"hd_qu_tw" => "twitter_handle",
			"hd_qu_share_text" => "share_text",
			"hd_qu_authors" => "allow_authors_access",
			"hd_qu_percent" => "enable_percent_results",
			"hd_qu_the_content" => "replace_the_content_filter",
			"hd_qu_legacy_scroll" => "enable_legacy_scroll",
			"hd_qu_heart" => "i_love_hd_quiz",
			"hd_qu_adcode" => "adset_code",
			"hd_qu_finish" => "translate_finish",
			"hd_qu_next" => "translate_next",
			"hd_qu_results" => "translate_results",
			"hd_qu_start" => "translate_quiz_start",
			"hd_qu_text_based_answers" => "translate_enter_answer_here",
			"hd_qu_select_all_apply" => "translate_select_all_that_apply"
		);

		foreach ($map as $k => $setting) {
			if (isset($data[$k]["value"])) {
				if (is_array($data[$k]["value"])) {
					$data[$k]["value"] = $data[$k]["value"][0];
				}
				$data_clean[$setting] = array("value" => $data[$k]["value"]);

				if ($k === "hd_qu_adcode") {
					$data_clean[$setting] = array("value" => $this->decode($data[$k]["value"]));
				}
			}
		}
		return $data_clean;
	}

	// old encryption function
	private function decode($ciphertext = "")
	{
		if ($ciphertext === "") {
			return "";
		}
		$c = base64_decode($ciphertext);
		$cipher = "AES-128-CBC";
		$ivlen = openssl_cipher_iv_length($cipher);
		$iv = substr($c, 0, $ivlen);
		$hmac = substr($c, $ivlen, $sha2len = 32);
		$ciphertext_raw = substr($c, $ivlen + $sha2len);
		$original_plaintext = stripslashes(openssl_decrypt($ciphertext_raw, $cipher, wp_salt(), OPENSSL_RAW_DATA, $iv));
		$calcmac = hash_hmac('sha256', $ciphertext_raw, wp_salt(), true);
		if (@hash_equals($hmac, $calcmac)) {
			return $original_plaintext;
		} else {
			return "";
		}
	}

	public function save($data)
	{
		if (!current_user_can("manage_options")) {
			$res = new stdClass();
			$res->status = "fail";
			$res->message = "Permission denied";
			return $res;
		}

		$data = new hdquiz\_hd_fields($this->fields, $data, "horizontal");
		$data = $data->get_values(false);

		update_option("hdq_settings", $data);

		$res = new stdClass();
		$res->status = "success";
		return $res;
	}

	public function display()
	{
		if (!current_user_can("manage_options")) {
			die();
		}
		$fields = new hdquiz\_hd_fields($this->fields, $this->data, "vertical");
		echo $fields->display();
	}
}
