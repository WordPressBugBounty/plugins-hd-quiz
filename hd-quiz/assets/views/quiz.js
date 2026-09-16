import { self as fetcher } from "../fetcher.js";

export const self = {
	get: async function (action, d = null) {
		console.log("getting the quiz ID " + d);
		self.setHash(d);
		let data = await self.getData(d);
		await self.render(data);
	},
	// creating a quiz and deleting a question both call get() directly rather than
	// through a hash change, so the address bar would still point at the previous
	// view and a reload would land somewhere else. pushState rather than the hash
	// setter, so this never re-triggers the router into a second fetch, and push
	// rather than replace so Back still returns to where the user came from.
	// When the router itself drives get() the hash already matches and this is a noop.
	setHash: function (d) {
		if (!d || !d[0]) {
			return;
		}
		const paged = d[1] ? d[1] : 1;
		const hash = paged > 1 ? `#/quiz/${d[0]}/${paged}` : `#/quiz/${d[0]}`;
		if (window.location.hash !== hash) {
			history.pushState(null, "", hash);
		}
	},
	getData: async function (d) {
		let paged = 1;
		if (d[1]) {
			paged = d[1];
		}
		let data = {
			quiz_id: d[0],
			paged: paged,
		};
		console.log(data);
		return await fetcher("hdq_get_view_quiz", data);
	},
	render: async function (data) {
		document.getElementById("hdq_content").innerHTML = data.html;
		document.getElementById("hdq_content").scrollTo(0, 0);
		document.getElementById("hdq_loading").classList.remove("active");

		self.search.init();

		_hd.init();
		HDQ.form.createEditors();
		HDQ.form.tabs();

		document.getElementById("hdq_copy_shortcode").addEventListener("click", function () {
			const el = this;
			if (el.classList.contains("active")) {
				return;
			}
			el.classList.add("active");
			let shortcode = el.innerText;
			navigator.clipboard.writeText(el.innerText);

			el.innerText = "copied to clipboard";
			setTimeout(function () {
				el.innerText = shortcode;
				el.classList.remove("active");
			}, 3000);
		});

		if (data.type === "personality") {
			self.personality.init();
		}

		HDQ.sort.init();

		self.question_order.init();

		const delete_el = document.getElementById("hd_delete_quiz");
		if (!delete_el) {
			return;
		}
		delete_el.addEventListener("click", async function () {
			const message = `You are about to delete this entire quiz and all attached questions. Continue?`; // HDQ_LOCALIZE
			if (confirm(message)) {
				deleteQuiz(this);
			}
		});

		async function deleteQuiz(el) {
			let data = {
				quiz_id: parseInt(el.getAttribute("data-quiz")),
			};
			let res = await fetcher("hdq_delete_quiz", data);
			console.log(res);
			HDQ.router.views.dashboard.get(null, []);
		}
		return data;
	},
	search: {
		init: function () {
			const questions = document.getElementsByClassName("hdq_quiz_item");
			if (questions.length <= 25) {
				return;
			}

			const searchEl = `<div id = "hdq_quiz_tabs_search_wrapper"><span class="hd_tooltip_item">?<span class="hd_tooltip"><div class="hd_tooltip_content">Press Enter to confirm your search for question titles. This feature is currently experimental.</div></span></span> <input type = "search" placeholder = "search..." id = "hdq_questions_search"/></div>`;
			document.getElementById("hdq_quiz_tabs_labels").insertAdjacentHTML("beforeend", searchEl);

			document.getElementById("hdq_questions_search").addEventListener("keyup", self.search.filter);
			document.getElementById("hdq_questions_search").addEventListener("click", function () {
				if (this.value !== "") {
					this.value = "";
					self.search.clear();
				}
			});
		},
		filter: function (ev) {
			if (ev.keyCode !== 13) {
				return;
			}

			const el = document.getElementById("hdq_questions_search");
			if (el.value.length === 0) {
				self.search.clear();
				return;
			}

			if (el.value.length >= 3) {
				const v = el.value.toLocaleUpperCase();
				const questions = document.getElementsByClassName("hdq_quiz_item");
				for (let i = 0; i < questions.length; i++) {
					let title = questions[i].getElementsByTagName("span")[1].innerText.toLocaleUpperCase();
					if (!title.includes(v)) {
						questions[i].classList.add("hdq_hidden");
					} else {
						questions[i].classList.remove("hdq_hidden");
					}
				}
			}
		},
		clear: function () {
			const questions = document.getElementsByClassName("hdq_quiz_item");
			for (let i = 0; i < questions.length; i++) {
				questions[i].classList.remove("hdq_hidden");
			}
		},
	},
	question_order: {
		init: function () {
			_hd.validate.field.hdq_field_question_order = self.question_order.validate; // set HDFields validation function
		},
		validate: async function (field) {
			let data = await self.question_order.getData(field);

			let v = {
				value: data,
				status: true,
			};
			return v;
		},
		getData: async function () {
			const questions = document.getElementsByClassName("hdq_quiz_question");
			let data = [];
			for (let i = 0; i < questions.length; i++) {
				let question_id = parseInt(questions[i].getAttribute("data-id"));
				data.push(question_id);
			}
			return data;
		},
	},
	personality: {
		saved: {
			hasAdded: false,
			hasSaved: false,
		},
		init: function () {
			// set HDFields validation function
			_hd.validate.field.hdq_field_personality_results = self.personality.validate;

			document.getElementById("hdq_add_new_personality_outcome").addEventListener("click", function () {
				self.personality.create();
			});

			self.personality.remove.init();

			document.getElementById("hd_save").addEventListener("click", function (event) {
				self.personality.saved.hasSaved = true; // note, not 100% accurate since we are not taking validation into account
			});

			document.getElementById("hdq_add_new_quiz").addEventListener("click", function (event) {
				if (self.personality.saved.hasAdded && !self.personality.saved.hasSaved) {
					if (document.getElementsByClassName("hdq_outcome_label").length > 1) {
						event.preventDefault();
						let status = confirm("You have added a new outcome but have not saved. Contunue to adding a new question?");
						if (status) {
							window.location = this.href;
						}
					}
				}
			});
		},
		remove: {
			init: function () {
				const items = document.getElementsByClassName("hdq_remove_outcome");
				for (let i = 0; i < items.length; i++) {
					items[i].addEventListener("click", function () {
						if (!confirm("Remove this outcome? Any answer weights your questions have set against it will be lost.")) {
							return;
						}
						this.parentElement.remove();
					});
				}
			},
		},
		// Outcome ids are permanent. Each answer stores its weights under "selected_<id>",
		// so regenerating an id orphans every weight pointing at it. Existing rows carry
		// their saved id in a hidden input and reuse it verbatim; only brand new rows mint one.
		newID: function (taken = []) {
			let id = "";
			do {
				id = "outcome_" + Date.now().toString(36) + Math.random().toString(36).slice(2, 7);
			} while (taken.indexOf(id) !== -1);
			return id;
		},
		validate: async function (field) {
			await tinyMCE.triggerSave();
			const data = [];
			const ids = [];
			let valid = true;

			const rows = field.getElementsByClassName("hd_input_item");
			for (let i = 0; i < rows.length; i++) {
				const label = rows[i].getElementsByClassName("hdq_outcome_label")[0];
				const content = rows[i].getElementsByClassName("hd_editor_input")[0];
				if (!label) {
					continue;
				}

				const id_input = rows[i].getElementsByClassName("hdq_outcome_id")[0];
				let id = id_input && id_input.value !== "" ? id_input.value : self.personality.newID(ids);
				if (id_input) {
					id_input.value = id;
				}
				ids.push(id);

				// make sure each label exists
				if (label.value == "") {
					valid = false;
					label.classList.add("hd_error");
				} else {
					label.classList.remove("hd_error");
				}

				data.push({
					label: label.value,
					id: id,
					content: content ? content.value : "",
				});
			}

			let v = {
				value: data,
				status: valid,
			};
			return v;
		},
		create: function () {
			self.personality.saved.hasAdded = true;
			const container = document.getElementById("personality_results");

			// collect the ids already on the page so the new one cannot collide
			const taken = [];
			const existing = container.getElementsByClassName("hdq_outcome_id");
			for (let i = 0; i < existing.length; i++) {
				taken.push(existing[i].value);
			}
			const outcomeID = self.personality.newID(taken);

			// label is just a friendly starting point, it has no bearing on the id
			let outcomeLabel = container.getElementsByClassName("hd_input_item").length;
			outcomeLabel = String.fromCharCode(outcomeLabel + "A".charCodeAt(0));

			const html = `<div class="hd_input_item">
	<div class="hdq_remove_outcome" title="Remove this outcome">x</div>
	<input type="hidden" class="hdq_outcome_id" value="${outcomeID}" />
	<label class="hd_input_label" for="hdq_result_${outcomeID}"><span class="hd_required_icon"></span> Outcome title</label>
	<input type="text" data-type="text" data-required="required" class="hd_input hdq_outcome_label" id="hdq_result_${outcomeID}" value="Result ${outcomeLabel}" placeholder="Result title..." data-tab="Results" />

	<div id="wp-hdq_result_content_${outcomeID}-wrap" class="wp-core-ui wp-editor-wrap tmce-active">
		<div id="wp-hdq_result_content_${outcomeID}-editor-tools" class="wp-editor-tools hide-if-no-js">
			<div id="wp-hdq_result_content_${outcomeID}-media-buttons" class="wp-media-buttons">
				<button type="button" id="insert-media-button" class="button insert-media add_media" data-editor="hdq_result_content_${outcomeID}"><span class="wp-media-buttons-icon"></span> Add Media</button>
			</div>
			<div class="wp-editor-tabs">
				<button type="button" id="hdq_result_content_${outcomeID}-tmce" class="wp-switch-editor switch-tmce" data-wp-editor-id="hdq_result_content_${outcomeID}">Visual</button>
				<button type="button" id="hdq_result_content_${outcomeID}-html" class="wp-switch-editor switch-html" data-wp-editor-id="hdq_result_content_${outcomeID}">Text</button>
			</div>
		</div>
		<div id="wp-hdq_result_content_${outcomeID}-editor-container" class="wp-editor-container">
			<div id="qt_hdq_result_content_${outcomeID}_toolbar" class="quicktags-toolbar hide-if-no-js"></div>
			<textarea
				class="hd_input hd_editor_input wp-editor-area"
				style="height: 240px"
				autocomplete="off"
				cols="40"
				name="hdq_result_content_${outcomeID}"
				id="hdq_result_content_${outcomeID}"
				data-type="editor"
				spellcheck="false"
				data-gramm="false"></textarea>
		</div>
	</div>
</div>`;
			document.getElementById("personality_results").insertAdjacentHTML("beforeend", html);
			HDQ.form.createEditors();
			self.personality.remove.init();
		},
	},
};
