const HDQ = {
	VARS: {},
	init: async function () {
		console.log("HD Quiz v" + HDQ_VERSION + " init [general]");
		HDQ.VARS = HDQ_DATA;
		HDQ.VARS.quiz.nonce = null;

		HDQ.el = document.getElementsByClassName("hdq_quiz_wrapper")[0];
		HDQ.VARS.timer = {
			active: false,
			current: 0,
			total: 0,
		};

		let init_actions = HDQ.VARS.hdq_init;
		if (typeof init_actions != "undefined" && init_actions != null) {
			for (let i = 0; i < init_actions.length; i++) {
				console.log(init_actions[i]);
				if (typeof window[init_actions[i]] === "function") {
					await HDQ.nonce(); // addon init functions may need to contact the server
					await window[init_actions[i]]();
				}
			}
		}

		HDQ.answers.multiple_choice_image = HDQ.answers.multiple_choice_text;
		HDQ.answers.select_all_apply_image = HDQ.answers.select_all_apply_text;
		HDQ.answers.init(); // when an answer is selected

		const finish = HDQ.el.getElementsByClassName("hdq_finsh_button");
		if (finish.length > 0) {
			finish[0].addEventListener("click", function () {
				HDQ.submit();
			});
		}

		HDQ.paginate.init();
		HDQ.timer.init();
		HDQ.kb();
	},
	_noncePromise: null,
	nonce: function () {
		if (HDQ.VARS.quiz.nonce !== null) {
			return Promise.resolve();
		}
		if (HDQ._noncePromise !== null) {
			return HDQ._noncePromise;
		}

		HDQ._noncePromise = (async function () {
			try {
				const nonce = await fetch(HDQ.VARS.quiz.ajax_url, {
					method: "POST",
					credentials: "same-origin",
					body: new URLSearchParams({
						action: "hdq_get_quiz_nonce",
					}),
				});
				const res = await nonce.json();
				if (res && res.data && typeof res.data.nonce === "string" && res.data.nonce !== "") {
					HDQ.VARS.quiz.nonce = res.data.nonce;
				} else {
					console.error("HD Quiz: nonce response was not valid", res);
				}
			} catch (e) {
				console.error("HD Quiz: could not fetch a nonce", e);
			} finally {
				HDQ._noncePromise = null; // a failed fetch can be retried by the next caller
			}
		})();
		return HDQ._noncePromise;
	},
	kb: function () {
		const items = document.getElementsByClassName("hdq_kb");
		for (let i = 0; i < items.length; i++) {
			items[i].addEventListener("keyup", function (ev) {
				if (ev.which == 32) {
					this.click();
				}
			});
		}
	},
	paginate: {
		init: function () {
			if (HDQ.VARS.quiz.wp_pagination != "" && HDQ.VARS.quiz.wp_pagination > 0) {
				HDQ.paginate.wpPagination();
			}

			// next buttons
			const items = HDQ.el.getElementsByClassName("hdq_jPaginate_button");
			for (let i = 0; i < items.length; i++) {
				items[i].addEventListener("click", function () {
					HDQ.paginate.next(this);
				});
			}
			HDQ.el.getElementsByClassName("hdq_finish")[0].classList.remove("hdq_hidden");

			if (HDQ.VARS.quiz.timer != "" && parseInt(HDQ.VARS.quiz.timer) >= 3 && HDQ.VARS.quiz.timer_per_question === "yes") {
				return; // don't allow previous buttons if timer-per question
			}

			// prev buttons
			const prev_buttons = HDQ.el.getElementsByClassName("hdq_prev_button");
			if (prev_buttons.length == 0) {
				return;
			}

			prev_buttons[0].remove(); // remove the first prev button

			for (let i = 0; i < prev_buttons.length; i++) {
				prev_buttons[i].classList.remove("hdq_hidden");
				prev_buttons[i].addEventListener("click", function () {
					HDQ.paginate.prev(this);
				});
			}
		},
		wpPagination: function () {
			// currentScore
			// totalQuestions
			const next_el = HDQ.el.getElementsByClassName("hdq_next_button");
			for (let i = 0; i < next_el.length; i++) {
				let href = next_el[i].getAttribute("href");
				if (href === null) {
					continue;
				}
				next_el[i].addEventListener("click", function (ev) {
					ev.preventDefault();
					if (this.classList.contains("hdq_disable")) {
						return;
					}
					this.classList.add("hdq_disable");
					this.innerText = "...";
					let current_score = parseInt(document.getElementById("hdq_current_score").value);
					let total_questions = parseInt(document.getElementById("hdq_total_questions").value);

					const questions = HDQ.el.getElementsByClassName("hdq_question");
					for (let i = 0; i < questions.length; i++) {
						let type = questions[i].getAttribute("data-type");
						if (type !== "question_as_title") {
							total_questions = total_questions + 1;
							let score = HDQ.questions.mark(questions[i]);
							current_score = parseInt(current_score) + parseInt(score[0]);
						}
					}
					let h = this.getAttribute("href");
					h = h + `?currentScore=${current_score}&totalQuestions=${total_questions}`;
					this.setAttribute("href", h);

					window.location.href = h;
				});
			}
		},
		grid_classes: ["layout_left", "layout_left_full", "layout_right", "layout_right_full"], // css grid classes Quiz Styler addon
		getDisplay() {
			let style = "block";
			for (let i = 0; i < HDQ.paginate.grid_classes.length; i++) {
				if (HDQ.el.getElementsByClassName("hdq_quiz")[0].classList.contains(HDQ.paginate.grid_classes[i])) {
					style = "grid";
					break;
				}
			}
			return style;
		},
		removeAll: function () {
			const items = HDQ.el.getElementsByClassName("hdq_jPaginate");
			for (let i = 0; i < items.length; i++) {
				items[i].classList.add("hdq_hidden");
			}
		},
		next: function (el) {
			if (!el) {
				return;
			}
			const questions = HDQ.el.getElementsByClassName("hdq_question");

			// hide all questions before pagination button
			for (let i = 0; i < questions.length; i++) {
				if (questions[i].compareDocumentPosition(el) === 4) {
					questions[i].classList.add("hdq_hidden");
					if (questions[i].nextElementSibling.classList.contains("hdq_adset_container")) {
						questions[i].nextElementSibling.style.display = "none";
					}
				} else {
					break;
				}
			}

			// show all questions after this, but before the next jPaginate
			// start by finding the next pagination section
			let next_paginate = false;
			const paginate_sections = HDQ.el.getElementsByClassName("hdq_jPaginate");
			for (let i = 0; i < paginate_sections.length; i++) {
				if (paginate_sections[i] === el.parentElement) {
					if (i + 1 <= paginate_sections.length) {
						next_paginate = paginate_sections[i + 1];
					}
				}
			}
			if (!next_paginate) {
				console.warn("HD QUIZ: Unable to find next pagination section");
				return;
			}
			next_paginate.style.display = "block";

			// Show the correct questions
			for (let i = 0; i < questions.length; i++) {
				if (questions[i].compareDocumentPosition(el) === 2 && questions[i].compareDocumentPosition(next_paginate) === 4) {
					questions[i].classList.remove("hdq_hidden");
					let display_style = HDQ.paginate.getDisplay();
					questions[i].style.display = display_style;
					if (questions[i].nextElementSibling.classList.contains("hdq_adset_container")) {
						questions[i].nextElementSibling.style.display = display_style;
					}
				}
			}

			el.parentElement.style.display = "none"; // hide the clicked on pagination section

			HDQ.el.getElementsByClassName("hdq_offset_div")[0].scrollIntoView({
				behavior: "smooth",
				block: "start",
				inline: "nearest",
			});
		},
		prev: function (el) {
			if (!el) {
				return;
			}

			// start by hiding all questions
			const questions = HDQ.el.getElementsByClassName("hdq_question");
			for (let i = 0; i < questions.length; i++) {
				questions[i].classList.add("hdq_hidden");
				if (questions[i].nextElementSibling.classList.contains("hdq_adset_container")) {
					questions[i].nextElementSibling.style.display = "none";
				}
			}

			// find the previous jPagination
			const jPaginate = HDQ.el.getElementsByClassName("hdq_jPaginate");

			// store indexes
			let paginate = {
				start: null,
				end: null,
			};

			for (let i = 0; i < jPaginate.length; i++) {
				let children = jPaginate[i].children;
				for (let ii = 0; ii < children.length; ii++) {
					if (children[ii] === el) {
						if (i > 0) {
							paginate.end = i - 1;
						}
						if (i > 1) {
							paginate.start = i - 2;
						}
						break;
					}
				}
			}

			if (paginate.start === null) {
				// from first question to paginate.end
				for (let i = 0; i < questions.length; i++) {
					if (questions[i].compareDocumentPosition(jPaginate[paginate.end]) === 4) {
						questions[i].classList.remove("hdq_hidden");
						let display_style = HDQ.paginate.getDisplay();
						questions[i].style.display = display_style;
						if (questions[i].nextElementSibling.classList.contains("hdq_adset_container")) {
							questions[i].nextElementSibling.style.display = display_style;
						}
					}
				}
				jPaginate[paginate.end].style.display = "block";
			} else {
				for (let i = 0; i < questions.length; i++) {
					if (questions[i].compareDocumentPosition(jPaginate[paginate.start]) === 2 && questions[i].compareDocumentPosition(jPaginate[paginate.end]) === 4) {
						questions[i].classList.remove("hdq_hidden");
						let display_style = HDQ.paginate.getDisplay();
						questions[i].style.display = display_style;
						if (questions[i].nextElementSibling.classList.contains("hdq_adset_container")) {
							questions[i].nextElementSibling.style.display = display_style;
						}
					}
				}
				jPaginate[paginate.end].style.display = "block";
			}
			el.parentElement.style.display = "none";

			HDQ.el.getElementsByClassName("hdq_offset_div")[0].scrollIntoView({
				behavior: "smooth",
				block: "start",
				inline: "nearest",
			});
		},
	},
	timer: {
		interval: null, // the actual timer
		count: function () {
			// create human time and update timer element text
			const el = document.getElementsByClassName("hdq_timer")[0];
			let minutes = parseInt(HDQ.VARS.timer.current / 60);
			minutes = minutes < 10 ? "0" + minutes : minutes;
			let seconds = HDQ.VARS.timer.current % 60;
			seconds = seconds < 10 ? "0" + seconds : seconds;
			let t = minutes + ":" + seconds;
			el.innerText = t;
			if (HDQ.VARS.timer.current > 10 && HDQ.VARS.timer.current < 30) {
				el.classList.add("hdq_timer_warning");
			} else if (HDQ.VARS.timer.current <= 10) {
				el.classList.remove("hdq_timer_warning");
				el.classList.add("hdq_timer_danger");
			}
			HDQ.VARS.timer.current = HDQ.VARS.timer.current - 1;
		},
		init: function () {
			if (typeof HDQ.VARS.quiz.timer === "undefined" || HDQ.VARS.quiz.timer == "" || parseInt(HDQ.VARS.quiz.timer) < 3) {
				return; // force minimum 3 second timer
			}
			let start_button = HDQ.el.getElementsByClassName("hdq_quiz_start");
			if (start_button.length > 0) {
				start_button[0].addEventListener("click", function () {
					this.remove();
					HDQ.timer.start();
				});
			} else {
				HDQ.timer.start(); // needed for users with timer + ads so that ads don't start hidden
			}
		},
		start: function () {
			// Add the timer to the page
			const html = `<div class = "hdq_timer"></div>`;
			document.body.insertAdjacentHTML("beforeend", html);

			HDQ.VARS.timer = {
				active: true,
				total: HDQ.VARS.quiz.timer,
				current: HDQ.VARS.quiz.timer,
			};

			// give dom time to paint
			setTimeout(function () {
				HDQ.timer.count();
			}, 50);

			// Show the quiz
			const quiz_el = HDQ.el.getElementsByClassName("hdq_quiz")[0];
			// if first question had paginate enabled, auto click
			if (HDQ.el.getElementsByClassName("hdq_quiz")[0].children[1].classList.contains("hdq_jPaginate")) {
				HDQ.el.getElementsByClassName("hdq_quiz")[0].children[1].getElementsByClassName("hdq_next_button")[0].click();
			}
			quiz_el.classList.remove("hdq_hidden");
			quiz_el.style.display = "block";

			if (HDQ.VARS.quiz.timer_per_question === "yes") {
				HDQ.paginate.removeAll();
				HDQ.questions.next();
				HDQ.timer.interval = setInterval(function () {
					HDQ.timer.question();
				}, 1000);
			} else {
				HDQ.timer.interval = setInterval(function () {
					HDQ.timer.quiz();
				}, 1000);
			}
		},
		quiz: function () {
			if (HDQ.VARS.timer.current > 0 && HDQ.VARS.timer.active == true) {
				HDQ.timer.count();
				return;
			}
			HDQ.timer.end(true);
		},
		question: function () {
			if (HDQ.VARS.timer.current > 0 && HDQ.VARS.timer.active == true) {
				HDQ.timer.count();
				return;
			}
			HDQ.timer.reset(true);
		},
		reset: function (next = false) {
			const el = document.getElementsByClassName("hdq_timer")[0];
			el.innerText = "0";
			el.classList = "hdq_timer";
			HDQ.VARS.timer.current = HDQ.VARS.timer.total;

			if (next) {
				HDQ.questions.next();
			}
		},
		end: function (submit = false) {
			const el = document.getElementsByClassName("hdq_timer")[0];
			el.classList = "hdq_timer hdq_timer_complete";
			HDQ.VARS.timer.active = false;
			clearInterval(HDQ.timer.interval);
			if (submit) {
				// quiz ended before user completed
				el.innerText = "0";
				// remembered so that a retry after a failed grade is still treated
				// as a timed out quiz
				HDQ.VARS.timer.expired = true;
				HDQ.submit();
			}
		},
	},
	questions: {
		jcount: 0, // used to count paginations
		mark: function (question, highlight = true) {
			const type = question.getAttribute("data-type");
			let score = HDQ.answers[type].mark(question, highlight);
			if (!highlight) {
				return score;
			}

			HDQ.questions.disable(question);

			// extra content area
			const extra_content_el = question.getElementsByClassName("hdq_question_after_text");
			if (extra_content_el.length > 0) {
				if (score[0] < 1 || HDQ.VARS.quiz.force_show_extra_content === "yes") {
					extra_content_el[0].style.display = "block";
				}
			}

			// remove submit buttons if exist
			const submit_answers_el = question.getElementsByClassName("hdq_submit_question_answers");
			while (submit_answers_el.length > 0) {
				submit_answers_el[0].remove();
			}
			return score;
		},
		// secure-mode marking. Highlights and score come from the server grade
		// result instead of from answer values stamped into the DOM.
		markSecure: function (question, result) {
			if (!result || result.skip) {
				return null;
			}
			const type = question.getAttribute("data-type");

			if (HDQ.VARS.quiz.mark_questions === "yes") {
				if (type === "text_based_answer") {
					const input = question.getElementsByClassName("hdq_option")[0];
					if (input) {
						if (result.mark_text === "wrong") {
							input.parentElement.classList.add("hdq_wrong");
							if (result.reveal_text && !input.parentElement.querySelector(".hdq_answered")) {
								input.insertAdjacentHTML("afterend", `<span class = " hdq_correct_not_selected hdq_answered">${result.reveal_text}</span>`);
							}
						} else if (result.mark_text === "correct") {
							input.parentElement.classList.add("hdq_correct");
						}
					}
				} else {
					const marks = result.marks || {};
					const inputs = question.getElementsByClassName("hdq_option");
					for (let i = 0; i < inputs.length; i++) {
						const id = inputs[i].getAttribute("data-answer");
						const cls = marks[id];
						if (!cls) {
							continue;
						}
						const container = inputs[i].parentElement.parentElement.parentElement;
						if (cls === "correct") {
							container.classList.add("hdq_correct");
						} else if (cls === "wrong") {
							container.classList.add("hdq_wrong");
						} else if (cls === "reveal") {
							container.classList.add("hdq_correct_not_selected");
						}
					}
				}
			}

			const score = [parseInt(result.score) || 0, parseInt(result.max) || 0, !!result.answered];

			// mirror the side effects of HDQ.questions.mark()
			HDQ.questions.disable(question);

			const extra_content_el = question.getElementsByClassName("hdq_question_after_text");
			if (extra_content_el.length > 0) {
				if (score[0] < 1 || HDQ.VARS.quiz.force_show_extra_content === "yes") {
					extra_content_el[0].style.display = "block";
				}
			}

			const submit_answers_el = question.getElementsByClassName("hdq_submit_question_answers");
			while (submit_answers_el.length > 0) {
				submit_answers_el[0].remove();
			}

			return score;
		},
		// secure-mode: grade a single question on the server and mark it.
		// The answer is read when this is called, not when the server replies.
		gradeSecure: async function (question) {
			const results = await HDQ.gradeQuestions([question]);
			const result = results ? results[0] : null;
			HDQ.questions.markSecure(question, result);
			return result;
		},
		showAll: function () {
			const questions = HDQ.el.getElementsByClassName("hdq_question");
			for (let i = 0; i < questions.length; i++) {
				questions[i].classList.remove("hdq_active_question");
				questions[i].classList.remove("hdq_hidden");
			}
		},
		hideAll: function () {
			const questions = HDQ.el.getElementsByClassName("hdq_question");
			for (let i = 0; i < questions.length; i++) {
				questions[i].classList.add("hdq_hidden");
			}
		},
		disableAll: function () {
			const questions = document.getElementsByClassName("hdq_question");
			for (let i = 0; i < questions.length; i++) {
				HDQ.questions.disable(questions[i]);
			}
		},
		disable: function (question) {
			const answers = question.getElementsByClassName("hdq_option");
			for (let i = 0; i < answers.length; i++) {
				answers[i].disabled = true;
			}
		},
		isVisible: function (question) {
			return question.offsetParent !== null || question.getClientRects().length > 0;
		},
		getPaginationButtonForQuestion: function (question) {
			const paginates = HDQ.el.getElementsByClassName("hdq_jPaginate");
			let lastPaginateBeforeQuestion = null;
			for (let i = 0; i < paginates.length; i++) {
				if (question.compareDocumentPosition(paginates[i]) === 2) {
					lastPaginateBeforeQuestion = paginates[i];
				} else if (question.compareDocumentPosition(paginates[i]) === 4) {
					break;
				}
			}
			if (!lastPaginateBeforeQuestion) {
				return null;
			}
			const buttons = lastPaginateBeforeQuestion.getElementsByClassName("hdq_next_button");
			return buttons.length > 0 ? buttons[0] : null;
		},
		enable: function (question) {
			const answers = question.getElementsByClassName("hdq_option");
			for (let i = 0; i < answers.length; i++) {
				answers[i].disabled = false;
			}
		},
		next: function () {
			// set the active question. used for timer-per question
			let current_question = HDQ.el.getElementsByClassName("hdq_active_question");
			if (current_question.length == 0) {
				current_question = HDQ.el.getElementsByClassName("hdq_question");
			}
			current_question = current_question[0];

			if (!current_question.classList.contains("hdq_active_question")) {
				current_question.classList.add("hdq_active_question");
				if (current_question.getAttribute("data-type") === "question_as_title") {
					HDQ.questions.next();
				}
				return;
			}

			const questions = HDQ.el.getElementsByClassName("hdq_question");

			// get the next question
			let found = false;
			for (let i = 0; i < questions.length; i++) {
				if (questions[i] === current_question) {
					if (i + 1 <= questions.length) {
						found = questions[i + 1];
					}
				}
			}

			// if there is no next question, end quiz
			if (!found) {
				if (typeof HDQ_SRP !== "undefined") {
					if (HDQ_SRP.VARS.position === "before_results") {
						HDQ.timer.end(false);
						current_question.classList.remove("hdq_active_question");
						HDQ.questions.disableAll();
						document.getElementById("hdq_srp_form").style.display = "block";
						return;
					}
				}
				HDQ.submit();
				return;
			}

			current_question.classList.remove("hdq_active_question");
			found.classList.add("hdq_active_question");

			if (found.getAttribute("data-type") === "question_as_title") {
				HDQ.questions.next();
				return;
			}

			HDQ.questions.disableAll();
			HDQ.questions.enable(found);

			if (HDQ.questions.isVisible(found)) {
				found.scrollIntoView({
					behavior: "smooth",
					block: "center",
					inline: "nearest",
				});
			} else {
				// Must be hidden behind paginate
				const paginate_button = HDQ.questions.getPaginationButtonForQuestion(found);
				if (paginate_button) {
					HDQ.paginate.next(paginate_button);
				} else {
					console.warn("HD QUIZ: Unable to locate pagination button for next question");
				}
			}
			HDQ.timer.reset();
		},
	},
	answers: {
		init: function () {
			const questions = HDQ.el.getElementsByClassName("hdq_question");
			for (let i = 0; i < questions.length; i++) {
				let type = questions[i].getAttribute("data-type");
				if (HDQ.answers[type]) {
					HDQ.answers[type].init(questions[i]);
				} else {
					console.warn("Question type " + type + " does not exist");
				}
			}
		},
		multiple_choice_text: {
			init: function (question) {
				const answers = question.getElementsByClassName("hdq_option");
				for (let i = 0; i < answers.length; i++) {
					answers[i].addEventListener("change", function () {
						HDQ.answers.multiple_choice_text.select(question, this);
					});
				}
			},
			select: async function (question, answer) {
				const answers = question.getElementsByClassName("hdq_option");
				for (let i = 0; i < answers.length; i++) {
					answers[i].checked = false;
				}
				answer.checked = true;
				const per_question = HDQ.VARS.timer.active && HDQ.VARS.quiz.timer_per_question === "yes";

				if (HDQ.VARS.quiz.immediately_mark_answers === "yes") {
					if (HDQ.VARS.settings.secure_mode === "yes") {
						// With a timer per question the quiz moves on straight away and
						// the marks are applied whenever the server replies. Waiting
						// here would let this question's timer keep running during the
						// request, and if it ran out the quiz would advance twice.
						const grading = HDQ.questions.gradeSecure(question);
						if (!per_question) {
							await grading;
						}
					} else {
						HDQ.questions.mark(question);
					}
				}

				if (HDQ.VARS.quiz.stop_answer_reselect === "yes") {
					HDQ.questions.disable(question);
				}

				if (per_question) {
					HDQ.questions.next();
				}
			},
			mark: function (question, highlight = true) {
				let score = 0;
				let max = 0;
				let answered = false;
				const answers = question.getElementsByClassName("hdq_option");
				for (let i = 0; i < answers.length; i++) {
					if (answers[i].checked) {
						score = parseInt(answers[i].value);
						answered = true;
					}
					if (parseInt(answers[i].value) > max) {
						max = parseInt(answers[i].value);
					}
				}

				if (highlight) {
					if (HDQ.VARS.quiz.mark_questions === "yes") {
						for (let i = 0; i < answers.length; i++) {
							if (answers[i].checked) {
								if (parseInt(answers[i].value) > 0) {
									answers[i].parentElement.parentElement.parentElement.classList.add("hdq_correct");
								}
								if (parseInt(answers[i].value) <= 0) {
									answers[i].parentElement.parentElement.parentElement.classList.add("hdq_wrong");
								}
							} else {
								if (HDQ.VARS.quiz.mark_answers === "yes") {
									if (parseInt(answers[i].value) > 0) {
										answers[i].parentElement.parentElement.parentElement.classList.add("hdq_correct_not_selected");
									}
								}
							}
						}
					}
				}
				return [score, max, answered];
			},
		},
		multiple_choice_image: null,
		select_all_apply_text: {
			init: function (question) {
				const answers = question.getElementsByClassName("hdq_option");
				for (let i = 0; i < answers.length; i++) {
					answers[i].addEventListener("change", function () {
						HDQ.answers.select_all_apply_text.select(question, this);
					});
				}
			},
			select: async function (question, answer) {
				if (HDQ.VARS.quiz.stop_answer_reselect === "yes") {
					answer.disabled = true;
				}

				if (HDQ.VARS.quiz.immediately_mark_answers === "yes") {
					// we actually don't want to mark right away since multiple selections can be made
					// we only want to check when the current answer is incorrect
					if (HDQ.VARS.settings.secure_mode === "yes") {
						const results = await HDQ.gradeQuestions([question]);
						const result = results ? results[0] : null;
						const clickedId = answer.getAttribute("data-answer");
						const clickedWrong = result && result.marks && result.marks[clickedId] === "wrong";
						if (answer.checked && clickedWrong) {
							HDQ.questions.markSecure(question, result);
						} else {
							const submit_answers_el = question.getElementsByClassName("hdq_submit_question_answers");
							if (submit_answers_el.length > 0) {
								return;
							}
							const html = `<div class="hdq_submit_question_answers hdq_button hdq_kb" onclick = "HDQ.answers.select_all_apply_text.submit(this)" role="button" tabindex="0">${HDQ.VARS.settings.translate_submit}</div>`;
							question.insertAdjacentHTML("beforeend", html);
						}
					} else if (answer.checked && parseInt(answer.value) < 1) {
						HDQ.questions.mark(question);
					} else {
						const submit_answers_el = question.getElementsByClassName("hdq_submit_question_answers");
						if (submit_answers_el.length > 0) {
							return;
						}
						const html = `<div class="hdq_submit_question_answers hdq_button hdq_kb" onclick = "HDQ.answers.select_all_apply_text.submit(this)" role="button" tabindex="0">${HDQ.VARS.settings.translate_submit}</div>`;
						question.insertAdjacentHTML("beforeend", html);
					}
				}

				if (HDQ.VARS.timer.active && HDQ.VARS.quiz.timer_per_question === "yes") {
					const submit_answers_el = question.getElementsByClassName("hdq_submit_question_answers");
					if (submit_answers_el.length > 0) {
						return;
					}
					const html = `<div class="hdq_submit_question_answers hdq_button hdq_kb" onclick = "HDQ.questions.next()" role="button" tabindex="0">${HDQ.VARS.settings.translate_submit}</div>`;
					question.insertAdjacentHTML("beforeend", html);
				}
			},
			mark: function (question, highlight = true) {
				// need to get all correct answers for the point
				let score = 1;
				let answered = false;

				const answers = question.getElementsByClassName("hdq_option");
				for (let i = 0; i < answers.length; i++) {
					// if answer is correct, but wasn't selected
					if (parseInt(answers[i].value) > 0 && !answers[i].checked) {
						score = 0;
					}
					if (answers[i].checked && parseInt(answers[i].value) == 0) {
						score = 0;
					}
					if (answers[i].checked) {
						answered = true;
					}
				}

				if (highlight) {
					if (HDQ.VARS.quiz.mark_questions === "yes") {
						for (let i = 0; i < answers.length; i++) {
							if (answers[i].checked) {
								if (parseInt(answers[i].value) == 0) {
									answers[i].parentElement.parentElement.parentElement.classList.add("hdq_wrong");
								} else {
									if (score === 0) {
										answers[i].parentElement.parentElement.parentElement.classList.add("hdq_correct_not_selected");
									} else {
										answers[i].parentElement.parentElement.parentElement.classList.add("hdq_correct");
									}
								}
							} else {
								if (HDQ.VARS.quiz.mark_questions === "yes") {
									if (parseInt(answers[i].value) > 0) {
										answers[i].parentElement.parentElement.parentElement.classList.add("hdq_correct_not_selected");
									}
								}
							}
						}
					}
				}
				return [score, 1, answered];
			},
			submit: async function (el) {
				let question = el.parentElement;
				if (HDQ.VARS.settings.secure_mode === "yes") {
					const results = await HDQ.gradeQuestions([question]);
					HDQ.questions.markSecure(question, results ? results[0] : null);
				} else {
					HDQ.questions.mark(question);
				}
				el.remove();
			},
		},
		select_all_apply_image: null,
		text_based_answer: {
			init: function (question) {
				const answers = question.getElementsByClassName("hdq_option")[0];
				answers.addEventListener("change", function () {
					HDQ.answers.text_based_answer.select(question, this);
				});
			},
			select: async function (question, answer) {
				const per_question = HDQ.VARS.timer.active && HDQ.VARS.quiz.timer_per_question === "yes";

				if (HDQ.VARS.quiz.immediately_mark_answers === "yes") {
					if (HDQ.VARS.settings.secure_mode === "yes") {
						// With a timer per question the quiz moves on straight away and
						// the marks are applied whenever the server replies. Waiting
						// here would let this question's timer keep running during the
						// request, and if it ran out the quiz would advance twice.
						const grading = HDQ.questions.gradeSecure(question);
						if (!per_question) {
							await grading;
						}
					} else {
						HDQ.questions.mark(question);
					}
				}

				if (HDQ.VARS.quiz.stop_answer_reselect === "yes") {
					HDQ.questions.disable(question);
				}

				if (per_question) {
					HDQ.questions.next();
				}
			},
			mark: function (question, highlight = true) {
				let score = 0;
				let answered = false;
				const answer = question.getElementsByClassName("hdq_option")[0];
				let value = answer.value.toLocaleUpperCase().trim();
				if (value !== "") {
					answered = true;
				}
				let answers = answer.getAttribute("data-answers");
				answers = decodeURIComponent(answers);
				answers = HDQ.answers.text_based_answer.decodeHtml(answers);
				answers = JSON.parse(answers);
				for (let i = 0; i < answers.length; i++) {
					answers[i] = answers[i].toLocaleUpperCase().trim();
				}
				score = HDQ.answers.text_based_answer.isCorrect(answers, value);

				if (highlight) {
					if (HDQ.VARS.quiz.mark_questions === "yes") {
						if (score == 0) {
							if (!answer.parentElement.querySelector(".hdq_answered")) {
								console.log(answer);
								answer.parentElement.classList.add("hdq_wrong");
								if (HDQ.VARS.quiz.mark_answers === "yes") {
									answer.insertAdjacentHTML("afterend", `<span class = " hdq_correct_not_selected hdq_answered">${answers[0]}</div>`);
								}
							}
						} else {
							answer.parentElement.classList.add("hdq_correct");
						}
						return [score, 1, answered];
					}
				}
				return [score, 1, answered];
			},
			isCorrect: function (answers, value) {
				let correct = 0;
				for (let i = 0; i < answers.length; i++) {
					// an answer row the author left blank must not mark a blank
					// submission correct. The server-side grader skips these, so
					// leaving it in here would score the same quiz differently
					// depending on whether secure mode is on
					if (answers[i] === "") {
						continue;
					}
					// check for stemming
					if (answers[i][answers[i].length - 1] == "*") {
						const a = answers[i].slice(0, -1);
						if (a === value || value.startsWith(a)) {
							correct = 1;
						}
					}
					if (answers[i] === value) {
						correct = 1;
					}
				}
				return correct;
			},
			decodeHtml: function (html) {
				var txt = document.createElement("textarea");
				txt.innerHTML = html;
				return txt.value;
			},
		},
		question_as_title: {
			init: function (question) {},
			mark: function () {
				return null;
			},
		},
	},
	share: {
		init: function () {
			if (HDQ.VARS.settings.allow_social_media === "yes" && HDQ.VARS.quiz.share_quiz_results === "yes") {
				HDQ.share.twitter();
				HDQ.share.bluesky();
				HDQ.share.other();

				if (HDQ.VARS.settings.enhanced_facebook === "yes") {
					HDQ.share.facebook();
				}
			}
		},
		facebook: function () {
			let baseURL = window.location.origin + "/hd-quiz/share";
			baseURL += "?quiz_id=" + HDQ.VARS.quiz.quiz_id;
			baseURL += "&permalink=" + HDQ.VARS.quiz.permalink;
			baseURL += "&score=" + HDQ.VARS.hdq_score + "," + HDQ.VARS.hdq_score[1];
			baseURL += "&redirect=1";
			const el = document.getElementsByClassName("hdq_facebook");
			if (el.length === 0) {
				return;
			}
			el[0].setAttribute("href", "https://www.facebook.com/sharer/sharer.php?u=" + baseURL);
		},
		twitter: function () {
			let baseURL = "https://twitter.com/intent/tweet";
			let text = HDQ.VARS.settings.share_text;
			let score = HDQ.VARS.hdq_score[0] + "/" + HDQ.VARS.hdq_score[1];
			text = text.replaceAll("%score%", score);
			text = text.replaceAll("%quiz%", HDQ.VARS.quiz_name);

			if (HDQ.VARS.twitter != "") {
				baseURL += "?screen_name=" + HDQ.VARS.settings.twitter_handle;
			} else {
				baseURL += "?";
			}
			text = "&text=" + encodeURI(text);
			let url = "&url=" + encodeURI(HDQ.VARS.quiz.permalink);
			let hashtags = "&hashtags=hdquiz";
			let shareLink = baseURL + text + url + hashtags;
			const el = HDQ.el.getElementsByClassName("hdq_twitter");
			if (el.length === 0) {
				return;
			}
			el[0].setAttribute("href", shareLink);
		},
		bluesky: function () {
			let baseURL = "https://bsky.app/intent/compose";
			let text = HDQ.VARS.settings.share_text;
			let score = HDQ.VARS.hdq_score[0] + "/" + HDQ.VARS.hdq_score[1];
			text = text.replaceAll("%score%", score);
			text = text.replaceAll("%quiz%", HDQ.VARS.quiz_name);
			text = text + " " + encodeURI(HDQ.VARS.quiz.permalink) + " #hdquiz";
			const shareLink = baseURL + "?text=" + encodeURI(text);
			const el = HDQ.el.getElementsByClassName("hdq_bluesky");
			if (el.length === 0) {
				return;
			}
			el[0].setAttribute("href", shareLink);
		},
		other: function () {
			// for the most part, only available on mobile devices
			let el = HDQ.el.getElementsByClassName("hdq_share_other");
			if (el.length === 0) {
				return;
			}
			el = el[0];

			try {
				if (!navigator.canShare) {
					el.remove();
				}
			} catch (err) {
				el.remove();
			}

			el.addEventListener("click", async function () {
				let text = HDQ.VARS.settings.share_text;
				let score = HDQ.VARS.hdq_score[0] + "/" + HDQ.VARS.hdq_score[1];
				text = text.replaceAll("%score%", score);
				text = text.replaceAll("%quiz%", HDQ.VARS.quiz_name);

				const data = {
					title: "HD Quiz",
					text: text,
					url: HDQ.VARS.quiz.permalink,
				};

				try {
					await navigator.share(data);
				} catch (err) {
					console.warn(err);
				}
			});
		},
	},
	submitAction: async function (action) {
		console.log("onSumbit action: " + action);

		await HDQ.nonce();

		let data = {
			quizID: HDQ.VARS.quiz.quiz_id,
			score: HDQ.VARS.hdq_score,
		};

		// if this is also a JS function, store data
		if (typeof window[action] !== "undefined") {
			let extra = {};
			data[action] = await window[action]();
			data["extra"] = data[action]; // for legacy
		}

		console.log(data);

		const formdata = new FormData();
		formdata.append("action", action);
		formdata.append("data", JSON.stringify(data));
		formdata.append("nonce", HDQ.VARS.quiz.nonce);

		let res = await fetch(HDQ.VARS.quiz.ajax_url, {
			method: "POST",
			credentials: "same-origin",
			body: formdata,
		});
		res = await res.text();
		console.log(res);
	},
	redirect: {
		init: async function () {
			if (!HDQ.VARS.quiz.quiz_redirect_url || HDQ.VARS.quiz.quiz_redirect_url == "") {
				return;
			}
			HDQ.redirect.delay();
		},
		delay: function () {
			let timeout = 0;
			timeout = parseInt(HDQ.VARS.quiz.quiz_redirect_delay) + 1;
			timeout = timeout * 1000;
			setTimeout(() => {
				window.location.href = HDQ.VARS.quiz.quiz_redirect_url;
			}, timeout);
		},
	},
	gradeQuestions: async function (questions) {
		// Secure mode: send the user's own answers to the server and let it grade
		// them. The full answer key is never sent to the browser.
		// Returns null if grading could not be completed.
		// The answers are read first, before anything is awaited, so what gets
		// graded is exactly what was selected at the moment this was called - a
		// timer running out must not leave a window to keep answering.
		let payload = [];
		for (let i = 0; i < questions.length; i++) {
			const question = questions[i];
			const type = question.getAttribute("data-type");
			let selected;
			if (type === "text_based_answer") {
				const input = question.getElementsByClassName("hdq_option")[0];
				selected = input ? input.value : "";
			} else if (type === "question_as_title") {
				selected = [];
			} else {
				selected = [];
				const inputs = question.getElementsByClassName("hdq_option");
				for (let ii = 0; ii < inputs.length; ii++) {
					if (inputs[ii].checked) {
						selected.push(parseInt(inputs[ii].getAttribute("data-answer")));
					}
				}
			}
			payload.push({ question_id: parseInt(question.getAttribute("data-id")), selected: selected });
		}

		await HDQ.nonce();
		if (HDQ.VARS.quiz.nonce === null) {
			console.error("HD Quiz: unable to grade, no nonce available");
			return null;
		}

		const formdata = new FormData();
		formdata.append("action", "hdq_grade_questions");
		formdata.append("data", JSON.stringify({ quiz_id: HDQ.VARS.quiz.quiz_id, answers: payload }));
		formdata.append("nonce", HDQ.VARS.quiz.nonce);

		// a request that never answers would otherwise leave the quiz hanging
		const controller = new AbortController();
		const timeout = setTimeout(function () {
			controller.abort();
		}, 20000);

		let res = null;
		try {
			res = await fetch(HDQ.VARS.quiz.ajax_url, {
				method: "POST",
				credentials: "same-origin",
				body: formdata,
				signal: controller.signal,
			});
			res = await res.json();
		} catch (e) {
			console.error("HD Quiz: error grading quiz", e);
			return null;
		} finally {
			clearTimeout(timeout);
		}
		if (!res || !res.status || !Array.isArray(res.data)) {
			console.error("HD Quiz: error grading quiz", res);
			return null;
		}
		return res.data;
	},
	submit: async function () {
		const questions = HDQ.el.getElementsByClassName("hdq_question");
		// A timer running out takes priority over force answers: the quiz is over,
		// so it is submitted with whatever has been answered.
		if (HDQ.VARS.quiz.force_answers === "yes" && HDQ.VARS.quiz.timer_per_question !== "yes" && !HDQ.VARS.timer.expired) {
			for (let i = 0; i < questions.length; i++) {
				let s = HDQ.questions.mark(questions[i], false);
				if (s !== null) {
					questions[i].classList.remove("hdq_answer_required");
					if (!s[2]) {
						HDQ.paginate.removeAll();
						HDQ.questions.showAll();

						console.warn("You must fill out all questions");
						questions[i].scrollIntoView({
							behavior: "smooth",
							block: "center",
							inline: "nearest",
						});
						questions[i].classList.add("hdq_answer_required");

						HDQ.el.getElementsByClassName("hdq_finish")[0].classList.remove("hdq_hidden");
						return;
					}
				}
			}
		}

		if (HDQ.VARS.timer.active) {
			HDQ.timer.end(false);
		}

		// secure mode: grade on the server before anything else is sent or changed,
		// so a failed request can simply be retried with the finish button
		let secure_results = null;
		const grading_error = HDQ.el.getElementsByClassName("hdq_grading_error");
		while (grading_error.length > 0) {
			grading_error[0].remove();
		}
		if (HDQ.VARS.settings.secure_mode === "yes") {
			if (HDQ.VARS.grading) {
				return; // already waiting on the server
			}
			HDQ.VARS.grading = true;

			// The quiz is over at this point, whether the user finished or a
			// timer ran out, so lock the answers in. They stay locked if grading
			// fails: what gets graded on a retry is what was submitted.
			HDQ.questions.disableAll();

			// the whole quiz still has to be graded, so do not give up on the
			// first failed request
			const attempts = 3;
			for (let a = 0; a < attempts && secure_results === null; a++) {
				if (a > 0) {
					await new Promise(function (resolve) {
						setTimeout(resolve, a * 1500);
					});
				}
				secure_results = await HDQ.gradeQuestions(questions);
			}
			HDQ.VARS.grading = false;

			if (secure_results === null) {
				const finish_el = HDQ.el.getElementsByClassName("hdq_finish")[0];
				let retry = "";
				if (finish_el.getElementsByClassName("hdq_finsh_button").length > 0) {
					// the finish button may never have been shown (timer ran out part
					// way through, or timer-per-question)
					finish_el.classList.remove("hdq_hidden");
					finish_el.style.display = "block";
				} else {
					// an addon removed the finish button (Save Results Pro does when
					// its form sits before the results), so the message has to
					// carry its own way to try again
					const label = HDQ.VARS.settings.translate_finish || "Try again";
					retry = `<div class = "hdq_button hdq_kb hdq_grading_retry" role = "button" tabindex = "0">${label}</div>`;
				}
				finish_el.insertAdjacentHTML("beforebegin", `<div class = "hdq_grading_error" role = "alert" style = "text-align: center"><p>Unable to grade your quiz. Please check your connection and try again.</p>${retry}</div>`);
				const error_el = HDQ.el.getElementsByClassName("hdq_grading_error")[0];
				const retry_el = error_el.getElementsByClassName("hdq_grading_retry")[0];
				if (retry_el) {
					retry_el.addEventListener("click", function () {
						HDQ.submit();
					});
					retry_el.addEventListener("keyup", function (ev) {
						if (ev.which == 32) {
							this.click();
						}
					});
				}
				error_el.scrollIntoView({
					behavior: "smooth",
					block: "center",
					inline: "nearest",
				});
				return;
			}
		}

		HDQ.paginate.removeAll();

		for (let i = 0; i < HDQ.VARS.hdq_before_submit.length; i++) {
			await HDQ.nonce();
			await HDQ.submitAction(HDQ.VARS.hdq_before_submit[i]);
		}

		let score = [0, 0]; // x / y
		if (HDQ.VARS.settings.secure_mode === "yes") {
			// secure mode: apply the marks the server returned
			const results = secure_results;
			let byId = {};
			for (let i = 0; i < results.length; i++) {
				byId[results[i].question_id] = results[i];
			}
			for (let i = 0; i < questions.length; i++) {
				const qid = parseInt(questions[i].getAttribute("data-id"));
				let s = HDQ.questions.markSecure(questions[i], byId[qid]);
				if (s !== null) {
					score[0] = parseInt(score[0]) + parseInt(s[0]);
					score[1] = parseInt(score[1]) + parseInt(s[1]);
				}
			}
		} else {
			for (let i = 0; i < questions.length; i++) {
				let s = HDQ.questions.mark(questions[i], true);
				if (s !== null) {
					score[0] = parseInt(score[0]) + parseInt(s[0]);
					score[1] = parseInt(score[1]) + parseInt(s[1]);
				}
			}
		}

		if (HDQ.VARS.quiz.wp_pagination !== "" && HDQ.VARS.quiz.wp_pagination > 0) {
			let current_score = parseInt(document.getElementById("hdq_current_score").value);
			let total_questions = parseInt(document.getElementById("hdq_total_questions").value);
			score[0] = parseInt(score[0]) + parseInt(current_score);
			score[1] = parseInt(score[1]) + parseInt(total_questions);
		}

		if (typeof HDQ.VARS.hdq_score === "undefined") {
			HDQ.VARS.hdq_score = score;
		} else {
			score = HDQ.VARS.hdq_score;
		}

		let status = false;
		let percent = (score[0] / score[1]) * 100;
		if (percent >= HDQ.VARS.quiz.quiz_pass_percentage) {
			status = true;
		}

		HDQ.share.init();

		if (HDQ.VARS.quiz.hide_questions_after_completion === "yes") {
			HDQ.questions.hideAll();
		} else {
			HDQ.questions.showAll();
		}

		const results = HDQ.el.getElementsByClassName("hdq_results_wrapper")[0];
		results.style.display = "block";
		if (status) {
			results.getElementsByClassName("hdq_result_pass")[0].style.display = "block";
		} else {
			results.getElementsByClassName("hdq_result_fail")[0].style.display = "block";
		}
		const result_el = results.getElementsByClassName("hdq_result")[0];
		// the separator lives inside the conditional so a hidden percentage
		// does not leave a dangling dash after the fraction
		let percentHTML = "";
		if (HDQ.VARS.settings.enable_percent_results === "yes") {
			percentHTML = `  - <span class = "hdq_result_percent">${percent.toFixed(2).replace(/[.,]00$/, "")}%</span>`;
		}
		result_el.innerHTML = `${score[0]} / ${score[1]}${percentHTML}`;

		HDQ.el.getElementsByClassName("hdq_loading_bar")[0].classList.add("hdq_animate");

		for (let i = 0; i < HDQ.VARS.hdq_submit.length; i++) {
			await HDQ.nonce();
			await HDQ.submitAction(HDQ.VARS.hdq_submit[i]);
		}

		setTimeout(function () {
			results.scrollIntoView({
				behavior: "smooth",
				block: "center",
				inline: "nearest",
			});
		}, 1200);

		HDQ.redirect.init();
	},
};

(function () {
	const el = document.getElementsByClassName("hdq_quiz");
	if (el.length === 1) {
		HDQ.init();
	} else {
		console.warn("HD Quiz: Multiple quizzes found on this page");
		const hd_warning = `<div class = "hdq_multiple_quizzes_warning"><p>HD Quiz: You have multiple quizzes running on this page. <br/>Due to the complexity of quizzes, only one quiz can be on a page at a time. Please place quizzes on separate pages.</p></div>`;
		for (let i = 0; i < el.length; i++) {
			el[i].insertAdjacentHTML("beforebegin", hd_warning);
		}
	}
})();
