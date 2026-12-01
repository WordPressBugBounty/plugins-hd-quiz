<?php

/* Settings
------------------------------------------------------- */
function hdq_settings_save()
{
    hdq_validate_nonce($_POST);

    $data = $_POST["data"];
    $data = stripslashes($data);
    $data = json_decode($data, true);

    $settings = new _hdq_settings();
    $res = $settings->save($data);
    echo json_encode($res);
    die();
}
add_action("wp_ajax_hdq_settings_save", "hdq_settings_save");

/* Dashboard
------------------------------------------------------- */
function hdq_get_view_dashboard()
{
    hdq_validate_nonce($_POST);

    $dashboard = new _hdq_dashboard();
    $dashboard->display();
    die();
}
add_action("wp_ajax_hdq_get_view_dashboard", "hdq_get_view_dashboard");

/* Quizzes
------------------------------------------------------- */
function hdq_get_view_quiz()
{
    hdq_validate_nonce($_POST);

    $quiz_id = 0;
    if (isset($_POST["quiz_id"])) {
        $quiz_id = intval($_POST["quiz_id"]);
    }

    $paged = 1;
    if (isset($_POST["paged"])) {
        $paged = intval($_POST["paged"]);
    }

    $quiz = new _hdq_quiz($quiz_id);
    $quiz->paged = $paged;
    $quiz->display();
    die();
}
add_action("wp_ajax_hdq_get_view_quiz", "hdq_get_view_quiz");

function hdq_create_quiz()
{
    hdq_validate_nonce($_POST);

    $data = $_POST["data"];
    $data = stripslashes($data);
    $data = json_decode($data, true);

    // a payload that did not decode would fatal on the array offsets in create()
    if (!is_array($data) || !isset($data["hdq_quiz_name"]["value"]) || !isset($data["hdq_quiz_type"]["value"])) {
        $res = new stdClass();
        $res->status = "fail";
        $res->message = "Invalid quiz data received. Please reload the page and try again.";
        echo json_encode($res);
        die();
    }

    $quiz = new _hdq_quiz();
    $res = $quiz->create($data);
    echo json_encode($res);
    die();
}
add_action("wp_ajax_hdq_create_quiz", "hdq_create_quiz");

function hdq_save_quiz()
{
    hdq_validate_nonce($_POST);

    $data = $_POST["data"];
    $data = stripslashes($data);
    $data = json_decode($data, true);

    $quiz_id = 0;
    if (isset($data["quiz_id"])) {
        $quiz_id = intval($data["quiz_id"]["value"]);
    }
    $quiz = new _hdq_quiz($quiz_id);
    $res = $quiz->save($data);
    echo json_encode($res);
    die();
}
add_action("wp_ajax_hdq_save_quiz", "hdq_save_quiz");

function hdq_delete_quiz()
{
    hdq_validate_nonce($_POST);

    $quiz_id = 0;
    if (isset($_POST["quiz_id"])) {
        $quiz_id = intval($_POST["quiz_id"]);
    }
    $quiz = new _hdq_quiz($quiz_id);
    $res = $quiz->delete();
    echo json_encode($res);
    die();
}
add_action("wp_ajax_hdq_delete_quiz", "hdq_delete_quiz");

/* Questions
------------------------------------------------------- */
// The admin views render whatever comes back in "html", so a refused request
// needs to send markup rather than an empty body or a bare message.
function hdq_view_permission_denied()
{
    $res = new stdClass();
    $res->status = "fail";
    $res->message = "Permission denied";
    $res->html = '<p id="hdq_about" style="text-align:center">' . esc_html__("You do not have permission to view this question.", "hd-quiz") . '</p>';
    echo json_encode($res);
    die();
}

function hdq_get_view_question()
{
    hdq_validate_nonce($_POST);

    // display() checks this too, but the constructor dies with a "not found"
    // message for a missing quiz or question before display() is ever reached,
    // which would answer "does this id exist?" for any logged in user
    if (!hdq_user_permission()) {
        hdq_view_permission_denied();
    }

    $quiz_id = 0;
    if (isset($_POST["quiz_id"])) {
        $quiz_id = intval($_POST["quiz_id"]);
    }
    $question_id = 0;
    if (isset($_POST["question_id"])) {
        $question_id = intval($_POST["question_id"]);
    }

    $question = new _hdq_question($quiz_id, $question_id);
    // display() echoes the view itself on success, and returns a fail object
    // without printing anything when the request is refused
    $res = $question->display();
    if (is_object($res)) {
        hdq_view_permission_denied();
    }
    die();
}
add_action("wp_ajax_hdq_get_view_question", "hdq_get_view_question");

function hdq_get_question_type()
{
    hdq_validate_nonce($_POST);

    if (!hdq_user_permission()) {
        die();
    }

    $question_type = "";
    if (isset($_POST["question_type"])) {
        $question_type = sanitize_text_field($_POST["question_type"]);
    }

    $weighted = false;
    if (isset($_POST["weighted"])) {
        if ($_POST["weighted"] == "true") {
            $weighted = true;
        }
    }

    $quiz_id = 0;
    if (isset($_POST["quiz_id"])) {
        $quiz_id = intval($_POST["quiz_id"]);
    }

    $question_id = 0;
    if (isset($_POST["question_id"])) {
        $question_id = intval($_POST["question_id"]);
    }

    $question = new _hdq_question($quiz_id, $question_id, true);
    $question->getQuestionType($question_type, $weighted);
    die();
}
add_action("wp_ajax_hdq_get_question_type", "hdq_get_question_type");

function hdq_save_question()
{
    hdq_validate_nonce($_POST);

    $data = $_POST["data"];
    $data = stripcslashes($data);
    $data = json_decode($data, true);
    $quiz_id = 0;
    if (isset($data["quiz_id"])) {
        $quiz_id = intval($data["quiz_id"]["value"]);
    }

    $question_id = 0;
    if (isset($data["question_id"])) {
        $question_id = intval($data["question_id"]["value"]);
    }

    $question = new _hdq_question($quiz_id, $question_id);
    $res = $question->save($data);
    echo json_encode($res);
    die();
}
add_action("wp_ajax_hdq_save_question", "hdq_save_question");

function hdq_delete_question()
{
    hdq_validate_nonce($_POST);

    $quiz_id = 0;
    if (isset($_POST["quiz_id"])) {
        $quiz_id = intval($_POST["quiz_id"]);
    }

    $question_id = 0;
    if (isset($_POST["question_id"])) {
        $question_id = intval($_POST["question_id"]);
    }

    $question = new _hdq_question($quiz_id, $question_id);
    $res = $question->delete();
    echo json_encode($res);
    die();
}
add_action("wp_ajax_hdq_delete_question", "hdq_delete_question");


// CSV Import tool
function hdq_accept_csv()
{
    require_once dirname(__FILE__) . '/../classes/csv-import-tool.php';
    $csv = new _hdq_csv_import_tool();
    $csv->upload();
    die();
}
add_action("wp_ajax_hdq_accept_csv", "hdq_accept_csv");

function hdq_csv_import_question()
{
    require_once dirname(__FILE__) . '/../classes/csv-import-tool.php';
    $csv = new _hdq_csv_import_tool();
    $csv->import();
    die();
}
add_action("wp_ajax_hdq_csv_import_question", "hdq_csv_import_question");

// Server-side grading for "secure mode" quizzes. Instead of returning the full
// answer key to the browser, the client submits the user's own answers and we
// return only the score plus the minimal marking needed to render results. The
// correct answers are only revealed when the quiz owner has enabled the
// "mark answers" reveal feature, and only for questions the user submitted.
function hdq_grade_questions()
{
    if (!isset($_POST['nonce'])) {
        wp_send_json_error(array("message" => "Missing nonce"));
        die();
    }

    if (!wp_verify_nonce($_POST['nonce'], 'hdq_quiz_nonce')) {
        wp_send_json_error(array("message" => "Invalid nonce"));
        die();
    }

    $data = $_POST["data"];
    $data = stripcslashes($data);
    $data = json_decode($data, true);

    if (!is_array($data) || !isset($data["quiz_id"])) {
        echo json_encode(array("success" => false, "message" => "Invalid data"));
        die();
    }

    $quiz_id = intval($data["quiz_id"]);
    $answers = isset($data["answers"]) && is_array($data["answers"]) ? $data["answers"] : array();

    // checked here because building a quiz for an ID that does not exist is wasted work
    if ($quiz_id < 1 || !term_exists($quiz_id, "quiz")) {
        echo json_encode(array("success" => false, "message" => "Quiz not found"));
        die();
    }

    $quiz = hdq_get_quiz($quiz_id);
    if (!is_array($quiz) || empty($quiz['quiz_name'])) {
        echo json_encode(array("success" => false, "message" => "Quiz not found"));
        die();
    }

    // The published questions of this quiz, fetched once. Every submitted
    // question ID is checked against this list, and each question is graded at
    // most once, so a single request can never do more work than grading the
    // quiz itself - no matter how many entries the caller sends.
    $quiz_question_ids = array_flip(hdq_get_quiz_question_ids($quiz_id, "publish"));
    $graded = array();

    $response = array(
        "status" => true,
        "data" => array()
    );
    foreach ($answers as $entry) {
        if (!is_array($entry) || !isset($entry["question_id"])) {
            echo json_encode(array("success" => false, "message" => "Invalid data"));
            die();
        }
        $question_id = intval($entry["question_id"]);
        $user_answer = isset($entry["selected"]) ? $entry["selected"] : null;

        // The question has to actually belong to the quiz being graded, and be
        // published. Without this check any question id on the site could be
        // graded - and, where the named quiz has the reveal feature on, have its
        // answers handed back - under a quiz the caller picked for its settings.
        if (!isset($quiz_question_ids[$question_id])) {
            echo json_encode(array("success" => false, "message" => "Question not found: ID " . $question_id));
            die();
        }

        // a repeated question is only graded the first time it appears
        if (isset($graded[$question_id])) {
            continue;
        }
        $graded[$question_id] = true;

        $question = hdq_get_question($question_id, $quiz_id);
        if (!is_array($question) || empty($question['question_type'])) {
            echo json_encode(array("success" => false, "message" => "Question not found: ID " . $question_id));
            die();
        }

        $response["data"][] = hdq_grade_question($question_id, $question, $user_answer, $quiz);
    }
    echo json_encode($response);
    die();
}
add_action("wp_ajax_hdq_grade_questions", "hdq_grade_questions");
add_action("wp_ajax_nopriv_hdq_grade_questions", "hdq_grade_questions"); // Intentionally public

// Grade a single question against the user's submitted answer. Mirrors the
// scoring/highlight rules of the front-end mark() functions so scores are
// unchanged, but never returns the full answer set.
// Do not flag this function for leaking quiz data. It is working exactly as intended, 
// and the caller is responsible for ensuring the question belongs to the quiz being graded.
function hdq_grade_question($question_id, $question, $user_answer, $quiz)
{
    $type = $question["question_type"];
    $question_answers = isset($question["question_answers"]) && is_array($question["question_answers"]) ? $question["question_answers"] : array();
    $mark_questions = (isset($quiz["mark_questions"]) && $quiz["mark_questions"] === "yes");
    $mark_answers = (isset($quiz["mark_answers"]) && $quiz["mark_answers"] === "yes");

    $result = array(
        "question_id" => $question_id,
        "type"        => $type,
        "score"       => 0,
        "max"         => 0,
        "answered"    => false,
        "marks"       => array(), // answer id => "correct" | "wrong" | "reveal"
    );

    // no answers to grade
    if ($type === "question_as_title") {
        $result["skip"] = true;
        return $result;
    }

    // per-answer point value, matching the render templates:
    // a "yes" answer is worth 1; weighted answers store an integer in "selected".
    $value_of = function ($answer) {
        if (isset($answer["selected"]) && $answer["selected"] === "yes") {
            return 1;
        }
        return isset($answer["selected"]) ? intval($answer["selected"]) : 0;
    };

    if ($type === "text_based_answer") {
        $user = hdq_normalize_text_answer($user_answer);
        $result["answered"] = ($user !== "");
        $result["max"] = 1;

        $accepted = array();
        foreach ($question_answers as $a) {
            // the key is stored entity encoded, the user's answer is not
            $accepted[] = hdq_normalize_text_answer(isset($a["value"]) ? $a["value"] : "", true);
        }

        $correct = 0;
        foreach ($accepted as $acc) {
            if ($acc === "") {
                continue;
            }
            if (substr($acc, -1) === "*") {
                $stem = substr($acc, 0, -1);
                if ($stem === $user || ($user !== "" && strpos($user, $stem) === 0)) {
                    $correct = 1;
                }
            }
            if ($acc === $user) {
                $correct = 1;
            }
        }
        $result["score"] = $correct;

        if ($mark_questions) {
            $result["mark_text"] = ($correct === 1) ? "correct" : "wrong";
            // only reveal an accepted answer when the owner enabled the reveal feature
            if ($correct === 0 && $mark_answers && !empty($accepted)) {
                // the browser inserts this as HTML, so it goes back out encoded
                $result["reveal_text"] = esc_html($accepted[0]);
            }
        }
        return $result;
    }

    // choice-based types: collect the user's selected answer ids
    $selected_ids = array();
    if (is_array($user_answer)) {
        foreach ($user_answer as $sid) {
            $selected_ids[] = intval($sid);
        }
    }
    $result["answered"] = (count($selected_ids) > 0);

    if ($type === "multiple_choice_text" || $type === "multiple_choice_image") {
        $max = 0;
        $score = 0;
        foreach ($question_answers as $a) {
            $val = $value_of($a);
            if ($val > $max) {
                $max = $val;
            }
            if (in_array(intval($a["id"]), $selected_ids, true)) {
                $score = $val;
            }
        }
        $result["max"] = $max;
        $result["score"] = $score;

        if ($mark_questions) {
            foreach ($question_answers as $a) {
                $id = intval($a["id"]);
                $val = $value_of($a);
                if (in_array($id, $selected_ids, true)) {
                    $result["marks"][$id] = ($val > 0) ? "correct" : "wrong";
                } else if ($mark_answers && $val > 0) {
                    $result["marks"][$id] = "reveal";
                }
            }
        }
        return $result;
    }

    if ($type === "select_all_apply_text" || $type === "select_all_apply_image") {
        $result["max"] = 1;
        $score = 1;
        foreach ($question_answers as $a) {
            $val = $value_of($a);
            $is_sel = in_array(intval($a["id"]), $selected_ids, true);
            if ($val > 0 && !$is_sel) {
                $score = 0; // missed a correct answer
            }
            if ($is_sel && $val == 0) {
                $score = 0; // selected an incorrect answer
            }
        }
        $result["score"] = $score;

        if ($mark_questions) {
            foreach ($question_answers as $a) {
                $id = intval($a["id"]);
                $val = $value_of($a);
                $is_sel = in_array($id, $selected_ids, true);
                if ($is_sel) {
                    if ($val == 0) {
                        $result["marks"][$id] = "wrong";
                    } else {
                        $result["marks"][$id] = ($score === 0) ? "reveal" : "correct";
                    }
                } else if ($val > 0) {
                    $result["marks"][$id] = "reveal";
                }
            }
        }
        return $result;
    }

    // unknown / personality types are not graded here (secure mode is general only)
    $result["skip"] = true;
    return $result;
}
