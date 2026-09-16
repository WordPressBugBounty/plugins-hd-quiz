const _hd = {
	// NOTE: a string. It is only ever printed, and it stopped being a number the
	// moment there was a patch release to name
	v: "0.5.1",
	data: {
		fields: {},
	},
	options: {
		tabAutoScroll: "", // null (default), or px count
		wrapper: document.body,
	},
	// NOTE: overwritten by wp_localize_script, these are the fallbacks
	i18n: {
		enterCharacters: "Enter %d or more characters",
		noResults: "No results found",
		invalidEmail: "Enter a valid email address",
		invalidWebsite: "Enter a valid URL",
		showPassword: "Show password",
		hidePassword: "Hide password",
		uploadImage: "upload image",
		galleryImage: "click to delete, drag and drop to reorder",
		repeaterRow: "Row %d",
		metaInvalid: "Some fields were not saved. Check the highlighted fields below the editor.",
		saved: "Saved",
		badResponse: "The server returned an unexpected response. Check the browser console and your PHP error log.",
	},
	init: function (root = document) {
		if (root === document) {
			console.log("HDFields init v" + _hd.v);
		}

		_hd.tabs.init(root); // set tab navigation
		_hd.radio.init(root); // set radio listeners
		_hd.images.init(root); // if any image or gallery inputs
		_hd.colour.init(root); // colour inputs
		_hd.image_toggle.init(root); // image toggles
		_hd.search_list.init(root); // searchable lists
		_hd.editor.init(root); // tinyMCE editors
		_hd.code.init(root); // CodeMirror editors
		_hd.range.init(root); // range sliders
		_hd.toggle.init(root); // single on / off switches
		_hd.password.init(root); // password reveal
		_hd.repeater.init(root); // repeatable rows
		_hd.kb.init(root); // keyboard click navigation
		_hd.conditions.init(root); // show and hide on other field values
		_hd.meta.init(root); // post and term meta boxes

		if (root === document) {
			let save_el = document.getElementById("hd_save");
			if (save_el) {
				_hd.bind(save_el, "click", _hd.save, "save");
			}
		}
	},
	/* Bind once
	-- init can be re-run over a subtree (a new repeater row, AJAX loaded tabs),
	-- so every listener is marked on the element itself. A JS property and not a
	-- data attribute, because a cloned template row must come back unbound
	------------------------------------------------------- */
	bind: function (el, event, fn, name = "") {
		const key = event + ":" + name;
		if (!el._hdBound) {
			el._hdBound = {};
		}
		if (el._hdBound[key]) {
			return false;
		}
		el._hdBound[key] = true;
		el.addEventListener(event, fn);
		return true;
	},
	tabs: {
		// currently only compatible with one tabbed container per page
		init: function (root = document) {
			const tab_nav_items = root.getElementsByClassName("hd_tab_nav_item");
			for (let i = 0; i < tab_nav_items.length; i++) {
				_hd.bind(tab_nav_items[i], "click", _hd.tabs.switch, "tabs");
			}

			// set tab_id for each and every element
			for (let i = 0; i < tab_nav_items.length; i++) {
				let id = tab_nav_items[i].getAttribute("data-id");
				let tab = document.getElementById("hd_tab_content_" + id);
				if (!tab) {
					console.warn("HDFields: tab " + id + " has no content section");
					continue;
				}
				let fields = tab.getElementsByClassName("hderp");

				for (let ii = 0; ii < fields.length; ii++) {
					fields[ii].setAttribute("data-tab", id);
				}
			}

			if (window.innerWidth < 740) {
				const tabWrapper = root.getElementsByClassName("hd_content_tabs");
				for (let i = 0; i < tabWrapper.length; i++) {
					if (!tabWrapper[i].classList.contains("hd_content_tabs_horizontal")) {
						tabWrapper[i].classList.add("hd_content_tabs_horizontal");
					}
				}
			}
		},
		switch: async function () {
			if (this.classList.contains("hd_tab_nav_item_active")) {
				return;
			}
			let id = this.getAttribute("data-id");
			await _hd.tabs.set(this, "hd_tab_nav_item_active");
			let el = document.getElementById("hd_tab_content_" + id);
			await _hd.tabs.set(el, "hd_tab_content_section_active");

			// keep the tablist telling a screen reader what the classes already say
			const items = document.getElementsByClassName("hd_tab_nav_item");
			for (let i = 0; i < items.length; i++) {
				items[i].setAttribute("aria-selected", items[i] === this ? "true" : "false");
			}

			if (_hd.options.tabAutoScroll === "") {
				document.getElementsByClassName("hd_tabs_anchor")[0].scrollIntoView({
					behavior: "smooth",
					block: "start",
					inline: "nearest",
				});
			} else {
				document.documentElement.scrollTop = _hd.options.tabAutoScroll;
			}
		},
		set: async function (el, className = "") {
			if (!el) {
				return;
			}
			let active = document.getElementsByClassName(className);
			while (active.length > 0) {
				active[0].classList.remove(className);
			}
			el.classList.add(className);
		},
	},
	kb: {
		init: function (root = document) {
			const items = root.getElementsByClassName("hd_kb");
			for (let i = 0; i < items.length; i++) {
				_hd.bind(items[i], "keydown", _hd.kb.press, "kb");
			}
		},
		press: function (ev) {
			if (ev.key !== " " && ev.key !== "Enter") {
				return;
			}
			// space scrolls the page unless we say otherwise
			ev.preventDefault();
			this.click();
		},
	},
	sortable: {
		// only one thing can be dragged at a time, so one slot each is enough
		held: null, // the item a handle is holding down
		dragging: null, // the item currently in flight
		init: function (parentEL) {
			Array.prototype.map.call(parentEL, (list) => {
				_hd.sortable.enableDragList(list);
			});
		},
		enableDragList: function (list) {
			Array.prototype.map.call(list.children, (item) => {
				_hd.sortable.enableDragItem(item);
			});
		},
		enableDragItem: function (item) {
			item.setAttribute("draggable", true);
			_hd.sortable.listen(item);
		},
		/* Drag by a handle
		-- draggable on the item itself takes over every click and text
		-- selection inside it, which is fine for a gallery thumbnail but not
		-- for a repeater row full of inputs. So the attribute goes on only
		-- while the handle is being held
		------------------------------------------------------- */
		enableDragHandle: function (item, handle) {
			handle._hdSortItem = item;
			// on the way in rather than on the press, so the attribute is
			// already there by the time the browser looks for it
			_hd.bind(handle, "mouseenter", _hd.sortable.hold, "sortable");
			_hd.bind(handle, "mousedown", _hd.sortable.hold, "sortable");
			_hd.bind(handle, "mouseleave", _hd.sortable.release, "sortable");
			_hd.sortable.listen(item);

			// a press that never turns into a drag still has to let go
			if (!document._hdSortableBound) {
				document._hdSortableBound = true;
				document.addEventListener("mouseup", _hd.sortable.release);
			}
		},
		listen: function (item) {
			item.ondragstart = _hd.sortable.handleDragStart;
			item.ondragover = _hd.sortable.handleDragOver;
			item.ondrop = _hd.sortable.handleDrop;
			item.ondragend = _hd.sortable.handleDragEnd;
		},
		hold: function () {
			_hd.sortable.release();
			if (!this._hdSortItem) {
				return;
			}
			_hd.sortable.held = this._hdSortItem;
			_hd.sortable.held.setAttribute("draggable", "true");
		},
		release: function () {
			// letting go part way through would drop the row on the spot
			if (!_hd.sortable.held || _hd.sortable.dragging) {
				return;
			}
			_hd.sortable.held.removeAttribute("draggable");
			_hd.sortable.held = null;
		},
		/* Picking something up
		-- NOTE: dataTransfer has to be written to, even though the reordering
		-- is done by moving the element rather than by reading anything back
		-- out. Firefox abandons a drag that carries no data, which is why
		-- sorting used to work everywhere except there
		------------------------------------------------------- */
		handleDragStart: function (ev) {
			// dragstart bubbles, so a selection dragged out of an input inside
			// the item would otherwise look like the item being picked up
			if (ev.target !== this) {
				return;
			}
			_hd.sortable.dragging = this;
			this.classList.add("drag-sort-active");
			if (!ev.dataTransfer) {
				return;
			}
			ev.dataTransfer.effectAllowed = "move";
			ev.dataTransfer.setData("text/plain", "");
		},
		/* Dragged over a sibling
		-- the item takes the place of whichever one the cursor is over, which
		-- needs no coordinates and so reads the same in a row of thumbnails as
		-- it does in a stack of repeater rows. The default has to be prevented
		-- or the sibling is never a legal place to drop
		------------------------------------------------------- */
		handleDragOver: function (ev) {
			const selectedItem = _hd.sortable.dragging;
			const list = this.parentNode;
			if (!selectedItem || selectedItem === this || selectedItem.parentNode !== list) {
				return;
			}
			ev.preventDefault();

			const movingDown = Array.prototype.indexOf.call(list.children, selectedItem) < Array.prototype.indexOf.call(list.children, this);
			list.insertBefore(selectedItem, movingDown ? this.nextSibling : this);
		},
		// the reordering happened on the way past, so nothing is left to drop
		handleDrop: function (ev) {
			// anything else being dropped, text into an input say, is not ours
			if (!_hd.sortable.dragging) {
				return;
			}
			ev.preventDefault();
		},
		handleDragEnd: function () {
			if (_hd.sortable.dragging !== this) {
				return;
			}
			this.classList.remove("drag-sort-active");
			_hd.sortable.dragging = null;
			_hd.sortable.release();

			// the list says what to do once its order has changed
			const list = this.parentNode;
			if (list && list._hdSorted) {
				list._hdSorted(list);
			}
		},
	},
	radio: {
		// NOTE: also drives button_group, the markup is the same
		init: function (root = document) {
			let radio = root.getElementsByClassName("hd_input_radio");
			for (let i = 0; i < radio.length; i++) {
				let input = radio[i].getElementsByClassName("hd_radio_input");
				for (let x = 0; x < input.length; x++) {
					_hd.bind(
						input[x],
						"change",
						function () {
							_hd.radio.change(input[x], radio[i]);
						},
						"radio",
					);
				}
			}
		},
		change: function (input, radio) {
			// once a radio option has been selected, radio value canot be unset
			let inputs = radio.getElementsByClassName("hd_radio_input");
			let hasSelection = false;
			for (let i = 0; i < inputs.length; i++) {
				if (inputs[i].checked == true) {
					hasSelection = true;
				}
			}
			if (!hasSelection) {
				if (inputs.length > 1) {
					input.checked = true;
					_hd.radio.setAria(radio);
					return;
				}
			}

			// now we ensure that only the current is checked
			if (input.checked != true) {
				_hd.radio.setAria(radio);
				return;
			}
			for (let i = 0; i < inputs.length; i++) {
				if (inputs[i] !== input) {
					inputs[i].checked = false;
				}
			}
			_hd.radio.setAria(radio);
		},
		// the inputs are checkboxes with exclusivity enforced here, so aria-checked
		// on the row is the only thing telling a screen reader this is a radio group
		setAria: function (radio) {
			const rows = radio.getElementsByClassName("hd_input_row");
			for (let i = 0; i < rows.length; i++) {
				const input = rows[i].getElementsByClassName("hd_radio_input")[0];
				if (!input) {
					continue;
				}
				rows[i].setAttribute("aria-checked", input.checked ? "true" : "false");
			}
		},
	},
	colour: {
		init: function (root = document) {
			const colours = root.getElementsByClassName("hd_colour");
			for (let i = 0; i < colours.length; i++) {
				_hd.bind(colours[i], "change", _hd.colour.change, "colour");
			}

			// the swatch opens the browser's own picker
			const swatches = root.getElementsByClassName("hd_colour_select");
			for (let i = 0; i < swatches.length; i++) {
				_hd.bind(swatches[i], "click", _hd.colour.open, "colour");
				const picker = swatches[i].getElementsByClassName("hd_colour_picker")[0];
				if (picker) {
					_hd.bind(picker, "input", _hd.colour.pick, "colour");
					_hd.bind(
						picker,
						"click",
						function (ev) {
							ev.stopPropagation(); // the swatch click would re-open it
						},
						"colour_stop",
					);
				}
			}
		},
		open: function () {
			const picker = this.getElementsByClassName("hd_colour_picker")[0];
			if (picker) {
				picker.click();
			}
		},
		pick: function () {
			const swatch = this.parentElement;
			const value = this.value.toUpperCase();
			swatch.style.backgroundColor = value;
			const id = swatch.getAttribute("data-id");
			const input = document.getElementById(id);
			if (input) {
				input.value = value;
				input.dispatchEvent(new Event("change", { bubbles: true }));
			}
		},
		change: function () {
			let value = this.value;
			value = value.toUpperCase();
			// nextSibling breaks the moment whitespace enters the markup
			const swatch = this.parentElement.getElementsByClassName("hd_colour_select")[0];
			if (value.length >= 4 && value[0] === "#") {
				if (value.length !== 4 && value.length !== 7) {
					return;
				}
				if (swatch) {
					swatch.style.backgroundColor = value;
					const picker = swatch.getElementsByClassName("hd_colour_picker")[0];
					if (picker && value.length === 7) {
						picker.value = value;
					}
				}
				this.value = value;
			} else if (value === "" && swatch) {
				swatch.style.backgroundColor = "";
			}
		},
	},
	range: {
		init: function (root = document) {
			const items = root.getElementsByClassName("hd_input_range");
			for (let i = 0; i < items.length; i++) {
				_hd.bind(items[i], "input", _hd.range.change, "range");
			}
		},
		change: function () {
			const output = this.parentElement.getElementsByClassName("hd_range_output")[0];
			if (output) {
				output.textContent = this.value;
			}
		},
	},
	toggle: {
		init: function (root = document) {
			const items = root.getElementsByClassName("hd_toggle_input");
			for (let i = 0; i < items.length; i++) {
				_hd.bind(items[i], "change", _hd.toggle.change, "toggle");
			}
		},
		change: function () {
			this.setAttribute("aria-checked", this.checked ? "true" : "false");
			_hd.toggle.text(this);
		},
		/* a state aware placeholder carries its pair on the input. A plain
		-- string placeholder carries neither, and then the text stands as the
		-- renderer wrote it */
		text: function (input) {
			const text = input.getAttribute(input.checked ? "data-on" : "data-off");
			if (text === null) {
				return;
			}
			const label = input.closest(".hd_label_input");
			if (!label) {
				return;
			}
			const visible = label.getElementsByClassName("hd_toggle_text")[0];
			if (visible) {
				visible.textContent = text;
			}
			// the switch itself carries the same text for assistive tech
			const aria = label.getElementsByClassName("hd_aria_label")[0];
			if (aria) {
				aria.textContent = text;
			}
		},
	},
	password: {
		init: function (root = document) {
			const items = root.getElementsByClassName("hd_password_reveal");
			for (let i = 0; i < items.length; i++) {
				_hd.bind(items[i], "click", _hd.password.reveal, "password");
			}
		},
		reveal: function () {
			const input = document.getElementById(this.getAttribute("data-id"));
			if (!input) {
				return;
			}
			const show = input.getAttribute("type") === "password";
			input.setAttribute("type", show ? "text" : "password");
			const label = show ? _hd.i18n.hidePassword : _hd.i18n.showPassword;
			this.setAttribute("title", label);
			this.setAttribute("aria-label", label);
		},
	},
	image_toggle: {
		init: function (root = document) {
			const toggleItems = root.getElementsByClassName("hd_image_toggle_item");
			for (let i = 0; i < toggleItems.length; i++) {
				_hd.bind(toggleItems[i], "click", _hd.image_toggle.change, "image_toggle");
			}

			const toggles = root.getElementsByClassName("hd_image_toggle");
			for (let i = 0; i < toggles.length; i++) {
				let sortable = toggles[i].getAttribute("data-sortable");
				if (sortable == 1) {
					const items = toggles[i].getElementsByClassName("hd_image_toggle_items");
					_hd.sortable.init(items);
					if (items[0]) {
						items[0]._hdSorted = _hd.image_toggle.sorted;
					}
				}
			}
		},
		/* After a drag
		-- the tiles carry the order, so the panels underneath them are put back
		-- in the same order, and the value is re-read from where the tiles
		-- ended up. Saving that order is what makes the sort survive a reload
		------------------------------------------------------- */
		sorted: function (items) {
			const field = items.closest(".hd_image_toggle");
			if (!field) {
				return;
			}
			const tiles = items.getElementsByClassName("hd_image_toggle_item");
			for (let i = 0; i < tiles.length; i++) {
				const content = field.querySelector('.hd_image_toggle_content[data-id = "' + tiles[i].getAttribute("data-id") + '"]');
				if (content) {
					field.appendChild(content); // each one moves to the end, in tile order
				}
			}
			_hd.image_toggle.setContent(field);
		},
		change: async function () {
			const item = this;
			const field = item.parentElement.parentElement;
			const multi = parseInt(field.getAttribute("data-multiple"));
			const required = field.getAttribute("data-required");
			let active = field.getElementsByClassName("active");
			let wasActive = false;
			if (item.classList.contains("active")) {
				wasActive = true;
			}

			if (multi) {
				await changeMulti();
				_hd.image_toggle.setContent(field);
			} else {
				await changeSingle();
				_hd.image_toggle.setContent(field);
			}

			async function changeMulti() {
				if (required) {
					if (wasActive && active.length > 1) {
						item.classList.toggle("active");
					} else if (!wasActive) {
						item.classList.toggle("active");
					}
				} else {
					item.classList.toggle("active");
				}
			}

			async function changeSingle() {
				while (active.length > 0) {
					active[0].classList.remove("active");
				}

				if (required) {
					if (!wasActive) {
						item.classList.add("active");
					}
				} else {
					if (!wasActive) {
						item.classList.add("active");
					}
				}
			}
		},
		setContent: function (field) {
			const activeContent = field.querySelectorAll(".hd_image_toggle_content.active");
			for (let i = 0; i < activeContent.length; i++) {
				activeContent[i].classList.remove("active");
			}

			const items = field.getElementsByClassName("hd_image_toggle_items")[0];
			const active = items.getElementsByClassName("active");
			let value = [];
			for (let i = 0; i < active.length; i++) {
				value.push(active[i].getAttribute("data-id"));
				let content = field.querySelector('.hd_image_toggle_content[data-id = "' + active[i].getAttribute("data-id") + '"]');
				if (content) {
					content.classList.add("active");
				}
			}
			field.setAttribute("data-value", JSON.stringify(value));

			// aria-pressed is what tells a screen reader which toggles are on
			const all = items.getElementsByClassName("hd_image_toggle_item");
			for (let i = 0; i < all.length; i++) {
				all[i].setAttribute("aria-pressed", all[i].classList.contains("active") ? "true" : "false");
			}
		},
	},
	images: {
		// NOTE: This handles gallery too
		init: function (root = document) {
			const images = root.getElementsByClassName("hd_image");
			for (let i = 0; i < images.length; i++) {
				_hd.bind(
					images[i],
					"click",
					function () {
						let options = {
							title: this.getAttribute("data-title"),
							button: this.getAttribute("data-button"),
							multiple: this.getAttribute("data-multiple"),
							accepts: this.getAttribute("data-accepts"),
						};
						_hd.images.load(this, options);
					},
					"images",
				);
			}

			// sortable
			const els = root.getElementsByClassName("hd_gallery_content");
			_hd.sortable.init(els);
		},
		load: function (el, options) {
			let type = el.getAttribute("data-type");
			let args = {
				title: options.title,
				button: {
					text: options.button,
				},
				multiple: options.multiple,
			};

			// the accepts component narrows what the media modal will offer
			if (options.accepts) {
				const types = options.accepts
					.split(",")
					.map((item) => item.trim())
					.filter((item) => item !== "");
				if (types.length > 0) {
					args.library = { type: types };
				}
			}

			let frame = (wp.media.frames.file_frame = wp.media(args));
			// When an image is selected, run a callback.
			frame.on("select", function () {
				let attachment = frame.state().get("selection");
				if (type === "image") {
					setImage(el, attachment);
				} else if (type === "gallery") {
					setGallery(el, attachment);
				} else {
					console.log(attachment);
				}
			});
			frame.open();

			function setImage(el, attachment) {
				attachment = attachment.first().toJSON();
				el.setAttribute("data-value", attachment.id);
				let image = attachment.url;
				if (attachment.sizes) {
					if (attachment.sizes.full) {
						image = attachment.sizes.full.url;
					}
					if (attachment.sizes.medium) {
						image = attachment.sizes.medium.url;
					}
				}
				el.innerHTML = `<img src = "${image}" alt = ""/>`;
				if (el.nextElementSibling) {
					el.nextElementSibling.classList.add("active");
				}
			}

			function setGallery(el, attachment) {
				attachment = attachment.toJSON();
				let id = el.getAttribute("id");
				const content = el.nextElementSibling;
				if (!content) {
					return;
				}
				const max = parseInt(el.getAttribute("data-max"), 10);

				for (let i = 0; i < attachment.length; i++) {
					if (!isNaN(max) && content.getElementsByClassName("hd_gallery_image").length >= max) {
						console.warn("HDFields: gallery " + id + " is limited to " + max + " images");
						break;
					}
					let iid = attachment[i].id;
					let image = attachment[i].url;
					if (attachment[i].sizes && attachment[i].sizes.thumbnail) {
						image = attachment[i].sizes.thumbnail.url;
					}
					let html = `<div class = "hd_gallery_image hd_kb" data-id = "${id}" data-type = "gallery" onClick = "_hd.images.remove(this)" data-value = "${iid}" role = "button" tabindex = "0" title = "${_hd.i18n.galleryImage}"><img src = "${image}" alt = "" draggable = "false"/></div>`;

					content.insertAdjacentHTML("beforeend", html);
				}
				_hd.sortable.init(document.getElementsByClassName("hd_gallery_content"));
				_hd.kb.init(content);
			}
		},
		remove: function (target) {
			let id = target.getAttribute("data-id");
			let type = target.getAttribute("data-type");
			if (type === "image") {
				removeImage(target, id);
			} else if (type === "gallery") {
				removeGallery(target);
			}

			function removeImage(target, id) {
				target.classList.remove("active");
				let el = document.getElementById(id);
				if (!el) {
					return;
				}
				el.textContent = _hd.i18n.uploadImage;
				el.setAttribute("data-value", 0);
			}

			function removeGallery(target) {
				target.remove();
			}
		},
	},
	search_list: {
		init: function (root = document) {
			const items = root.getElementsByClassName("hd_search_list");
			for (let i = 0; i < items.length; i++) {
				let input = items[i].getElementsByClassName("hd_input")[0];
				if (!input) {
					continue;
				}
				_hd.bind(
					input,
					"keyup",
					function () {
						_hd.search_list.check(this, items[i]);
					},
					"search_list",
				);
				_hd.bind(
					input,
					"focus",
					function () {
						items[i].classList.add("active");
						this.setAttribute("aria-expanded", "true");
					},
					"search_list",
				);

				/* Closing the dropdown
				-- The results carry tabindex, so clicking or tabbing to one
				-- blurs the input. Hiding on blur would pull the result out of
				-- the render tree between mousedown and mouseup, and then the
				-- click never fires at all. focusout carries where the focus is
				-- going, so a move that stays inside the field is ignored
				------------------------------------------------------- */
				_hd.bind(
					items[i],
					"focusout",
					function (ev) {
						const dropdown = this.getElementsByClassName("hd_search_list_open")[0];
						const next = ev.relatedTarget;
						if (next && (next === input || (dropdown && dropdown.contains(next)))) {
							return;
						}
						this.classList.remove("active");
						input.setAttribute("aria-expanded", "false");
					},
					"search_list",
				);
			}

			const chips = root.getElementsByClassName("hd_search_list_item");
			for (let i = 0; i < chips.length; i++) {
				_hd.bind(chips[i], "keydown", _hd.kb.press, "kb");
			}
		},
		check: async function (el, parent) {
			let value = el.value;
			let dropdown = parent.getElementsByClassName("hd_search_list_open")[0];

			// typing re-opens a dropdown that add() closed behind the last selection
			parent.classList.add("active");
			el.setAttribute("aria-expanded", "true");

			if (value.length < 3) {
				dropdown.textContent = _hd.i18n.enterCharacters.replace("%d", 3 - value.length);
				return;
			}
			dropdown.innerHTML = "";
			let options = el.getAttribute("data-list");
			try {
				options = JSON.parse(options);
			} catch (error) {
				console.error("HDFields: could not read the search list options", error);
				return;
			}
			if (!Array.isArray(options)) {
				return;
			}

			let results = [];
			let valueCompare = value.toUpperCase();
			for (let i = 0; i < options.length; i++) {
				let option = String(options[i].label === undefined ? "" : options[i].label).toUpperCase();
				if (option.includes(valueCompare)) {
					results.push(options[i]);
				}
			}
			if (results.length == 0) {
				dropdown.textContent = _hd.i18n.noResults;
				return;
			}

			let html = "";
			for (let i = 0; i < results.length; i++) {
				html += `<div class = "hd_search_list_result_item hd_kb" role = "option" tabindex = "0" onClick = "_hd.search_list.add(this)" data-id = "${parent.getAttribute("id")}" data-value = "${results[i]["value"]}">${results[i]["label"]}</div>`;
			}
			dropdown.innerHTML = html;
			_hd.kb.init(dropdown);
		},
		add: function (item) {
			let value = item.getAttribute("data-value");
			let label = item.innerText;
			let id = item.getAttribute("data-id");

			const wrapper = document.getElementById(id);
			if (!wrapper) {
				return;
			}
			const list = wrapper.getElementsByClassName("hd_search_list_wrapper")[0];

			// the same item could otherwise be added over and over
			const existing = list.getElementsByClassName("hd_search_list_item");
			for (let i = 0; i < existing.length; i++) {
				if (existing[i].getAttribute("data-value") === value) {
					return;
				}
			}

			const max = parseInt(list.getAttribute("data-max"), 10);
			if (!isNaN(max) && existing.length >= max) {
				console.warn("HDFields: search list " + id + " is limited to " + max + " items");
				return;
			}

			const html = `<span onClick = "_hd.search_list.remove(this)" class = "hd_search_list_item hd_kb" role = "button" tabindex = "0" data-value = "${value}">${label}</span>`;
			list.insertAdjacentHTML("beforeend", html);
			_hd.kb.init(list);

			const input = wrapper.getElementsByClassName("hd_input")[0];
			const dropdown = wrapper.getElementsByClassName("hd_search_list_open")[0];
			dropdown.textContent = _hd.i18n.enterCharacters.replace("%d", 3);
			input.value = "";

			/* Back to a clean field
			-- The result that was clicked has just been replaced, so focus is
			-- put back on the input, ready for the next search. That fires the
			-- focus handler and re-opens the dropdown, so the close comes after
			-- it. check() opens it again on the next keystroke
			------------------------------------------------------- */
			input.focus();
			wrapper.classList.remove("active");
			input.setAttribute("aria-expanded", "false");
		},
		remove: function (item) {
			item.remove();
		},
	},
	editor: {
		init: function (root = document) {
			const el = root.getElementsByClassName("hd_editor_input");
			for (let i = 0; i < el.length; i++) {
				el[i].setAttribute("data-type", "editor");
				if (el[i].classList.contains("hd_editor_required")) {
					el[i].setAttribute("data-required", "required");
				}
			}
		},
	},
	code: {
		/* CodeMirror
		-- wp_enqueue_code_editor hands the settings to the element, so there is
		-- nothing to guess here. It is absent when the user has turned syntax
		-- highlighting off, and then the plain textarea stands
		------------------------------------------------------- */
		waiting: false,
		observer: null,
		init: function (root = document) {
			const items = root.getElementsByClassName("hd_code");
			if (items.length === 0) {
				return;
			}

			/* Waiting for the bundle
			-- _hd_fields::display() declares code-editor as a dependency so the
			-- library prints first, but a form loaded over AJAX, or one rendered
			-- after the footer, cannot do that. Retrying on load costs nothing
			-- and covers both
			------------------------------------------------------- */
			if (typeof wp === "undefined" || !wp.codeEditor) {
				if (!_hd.code.waiting) {
					_hd.code.waiting = true;
					window.addEventListener("load", function () {
						_hd.code.waiting = false;
						_hd.code.init(document);
					});
				}
				return;
			}

			for (let i = 0; i < items.length; i++) {
				if (items[i]._hdCodeEditor) {
					continue;
				}
				const settings = items[i].getAttribute("data-code-editor");
				const id = items[i].getAttribute("id");
				if (!settings || !id) {
					continue;
				}
				try {
					items[i]._hdCodeEditor = wp.codeEditor.initialize(id, JSON.parse(settings));
					_hd.code.watch(items[i]._hdCodeEditor);
				} catch (error) {
					console.error("HDFields: could not start the code editor for " + id, error);
				}
			}
		},
		/* Blank until it is measured
		-- CodeMirror cannot work out its height inside a display:none tab, so
		-- it starts life drawing nothing and only catches up once something
		-- makes it refresh. Watching for the moment it is actually on screen
		-- covers every way a field gets revealed: a tab, a collapsed repeater
		-- row, or a conditional rule
		------------------------------------------------------- */
		watch: function (editor) {
			if (!editor || !editor.codemirror || typeof IntersectionObserver === "undefined") {
				return;
			}
			const wrapper = editor.codemirror.getWrapperElement();
			if (!wrapper) {
				return;
			}
			wrapper._hdCodeMirror = editor.codemirror;

			if (!_hd.code.observer) {
				_hd.code.observer = new IntersectionObserver(_hd.code.shown);
			}
			_hd.code.observer.observe(wrapper);
		},
		shown: function (entries) {
			for (let i = 0; i < entries.length; i++) {
				if (entries[i].isIntersecting && entries[i].target._hdCodeMirror) {
					entries[i].target._hdCodeMirror.refresh();
				}
			}
		},
	},
	repeater: {
		init: function (root = document) {
			const items = root.getElementsByClassName("hd_repeater");
			for (let i = 0; i < items.length; i++) {
				const add = items[i].querySelector(".hd_repeater_add");
				if (add) {
					_hd.bind(add, "click", _hd.repeater.add, "repeater");
				}
				const list = items[i].getElementsByClassName("hd_repeater_rows")[0];
				if (list) {
					list._hdSorted = _hd.repeater.sorted;
				}
				const rows = items[i].getElementsByClassName("hd_repeater_row");
				for (let r = 0; r < rows.length; r++) {
					_hd.repeater.bindRow(rows[r]);
				}
				_hd.repeater.setState(items[i]);
			}
		},
		// a dragged row lands in a new position, so the numbered titles move with it
		sorted: function (list) {
			const field = list.closest(".hd_repeater");
			if (field) {
				_hd.repeater.setState(field);
			}
		},
		bindRow: function (row) {
			const handle = row.getElementsByClassName("hd_repeater_handle")[0];
			if (handle) {
				_hd.sortable.enableDragHandle(row, handle);
			}
			const remove = row.getElementsByClassName("hd_repeater_remove")[0];
			if (remove) {
				_hd.bind(remove, "click", _hd.repeater.remove, "repeater");
			}
			const toggle = row.getElementsByClassName("hd_repeater_toggle")[0];
			if (toggle) {
				_hd.bind(toggle, "click", _hd.repeater.toggle, "repeater");
			}
			// the title is the obvious thing to click, the button is the one to tab to
			const title = row.getElementsByClassName("hd_repeater_row_title")[0];
			if (title) {
				_hd.bind(title, "click", _hd.repeater.toggle, "repeater");
			}
			// the title is whatever the labelled field currently says, so it has
			// to follow the typing rather than the saved value
			_hd.bind(row, "input", _hd.repeater.retitle, "repeater");
			_hd.bind(row, "change", _hd.repeater.retitle, "repeater");
		},
		toggle: function () {
			const row = this.closest(".hd_repeater_row");
			if (!row) {
				return;
			}
			const collapsed = row.classList.toggle("hd_repeater_row_collapsed");
			const button = row.getElementsByClassName("hd_repeater_toggle")[0];
			if (button) {
				button.setAttribute("aria-expanded", collapsed ? "false" : "true");
			}
		},
		expand: function (row) {
			row.classList.remove("hd_repeater_row_collapsed");
			const toggle = row.getElementsByClassName("hd_repeater_toggle")[0];
			if (toggle) {
				toggle.setAttribute("aria-expanded", "true");
			}
		},
		retitle: function () {
			_hd.repeater.setTitle(this);
		},
		/* Closed row titles
		-- data-label-field names one of the row's own children. Its id is
		-- namespaced parent__index__child, so match on the tail. The value is
		-- read through _hd.validate.field, the same single reader the
		-- conditional logic uses
		------------------------------------------------------- */
		setTitle: async function (row) {
			const title = row.getElementsByClassName("hd_repeater_row_title")[0];
			const field = row.closest(".hd_repeater");
			if (!title || !field) {
				return;
			}

			let value = "";
			const name = field.getAttribute("data-label-field") || "";
			if (name !== "") {
				const el = _hd.repeater.rowField(row, name);
				const type = el ? el.getAttribute("data-type") : "";
				if (el && type && _hd.validate.field[type]) {
					const v = await _hd.validate.field[type](el);
					value = Array.isArray(v.value) ? v.value.join(", ") : String(v.value);
				}
			}

			value = value.trim();
			if (value === "" || value === "hd_null") {
				value = _hd.i18n.repeaterRow.replace("%d", _hd.repeater.position(row));
			}
			title.textContent = value;
		},
		rowField: function (row, name) {
			const fields = row.getElementsByClassName("hderp");
			for (let i = 0; i < fields.length; i++) {
				const id = fields[i].getAttribute("id") || "";
				if (id === name || id.split("__").pop() === name) {
					return fields[i];
				}
			}
			return null;
		},
		// where the row sits now, not the index it was rendered with
		position: function (row) {
			const rows = row.parentElement.getElementsByClassName("hd_repeater_row");
			for (let i = 0; i < rows.length; i++) {
				if (rows[i] === row) {
					return i + 1;
				}
			}
			return 1;
		},
		add: function () {
			const field = this.closest(".hd_repeater");
			const rows = field.getElementsByClassName("hd_repeater_rows")[0];
			const max = parseInt(field.getAttribute("data-max"), 10);
			if (!isNaN(max) && rows.getElementsByClassName("hd_repeater_row").length >= max) {
				return;
			}

			const template = field.getElementsByClassName("hd_repeater_template")[0];
			if (!template) {
				return;
			}
			const index = _hd.repeater.nextIndex(field);
			rows.insertAdjacentHTML("beforeend", template.innerHTML.split("__INDEX__").join(index));

			const row = rows.lastElementChild;
			_hd.repeater.bindRow(row);
			_hd.init(row); // wire up whichever field types the new row contains
			_hd.repeater.setState(field);
		},
		// indexes only have to be unique inside the field, they are not positions
		nextIndex: function (field) {
			let next = 0;
			const rows = field.getElementsByClassName("hd_repeater_row");
			for (let i = 0; i < rows.length; i++) {
				const index = parseInt(rows[i].getAttribute("data-index"), 10);
				if (!isNaN(index) && index >= next) {
					next = index + 1;
				}
			}
			return next;
		},
		remove: function () {
			const field = this.closest(".hd_repeater");
			const row = this.closest(".hd_repeater_row");
			const min = parseInt(field.getAttribute("data-min"), 10);
			if (!isNaN(min) && field.getElementsByClassName("hd_repeater_row").length <= min) {
				return;
			}
			row.remove();
			_hd.repeater.setState(field);
		},
		setState: function (field) {
			const rows = field.getElementsByClassName("hd_repeater_row");
			const count = rows.length;
			const min = parseInt(field.getAttribute("data-min"), 10);
			const max = parseInt(field.getAttribute("data-max"), 10);

			// removing a row shifts every fallback "Row 3" title below it
			for (let i = 0; i < count; i++) {
				_hd.repeater.setTitle(rows[i]);
			}

			const add = field.getElementsByClassName("hd_repeater_add")[0];
			if (add) {
				add.disabled = !isNaN(max) && count >= max;
			}
			const remove = field.getElementsByClassName("hd_repeater_remove");
			const atMin = !isNaN(min) && count <= min;
			for (let i = 0; i < remove.length; i++) {
				remove[i].disabled = atMin;
			}
		},
	},
	conditions: {
		/* Conditional logic
		-- data-conditions on the hd_input_item wrapper, evaluated against the
		-- live value of the field it names. The value is read through
		-- _hd.validate.field so there is only ever one value reader
		------------------------------------------------------- */
		init: function (root = document) {
			const items = root.querySelectorAll("[data-conditions]");
			for (let i = 0; i < items.length; i++) {
				if (items[i]._hdConditions) {
					continue;
				}
				try {
					items[i]._hdConditions = JSON.parse(items[i].getAttribute("data-conditions"));
				} catch (error) {
					console.error("HDFields: could not read the conditions on a field", error);
					items[i]._hdConditions = [];
				}
			}

			if (!document._hdConditionsBound) {
				document._hdConditionsBound = true;
				// NOTE: debounced. An evaluate walks every conditional field on
				// the page and awaits a value read per rule, and input fires on
				// every keystroke. click is bound as well as change because an
				// image toggle tile and a repeater row fire neither
				document.addEventListener("change", _hd.conditions.schedule);
				document.addEventListener("input", _hd.conditions.schedule);
				document.addEventListener("click", _hd.conditions.schedule);
			}
			_hd.conditions.evaluate();
		},
		// short enough to feel immediate, long enough that a burst of keystrokes
		// costs one pass rather than one each
		timer: null,
		schedule: function () {
			window.clearTimeout(_hd.conditions.timer);
			_hd.conditions.timer = window.setTimeout(function () {
				_hd.conditions.timer = null; // so flush() knows nothing is owing
				_hd.conditions.evaluate();
			}, 50);
		},
		/* Catch up before reading
		-- A collect decides what was out of sight from the hd_hidden classes, so
		-- a save landing inside the debounce window would read the state as it
		-- was a moment ago. Nothing is pending unless something changed
		------------------------------------------------------- */
		flush: async function () {
			if (_hd.conditions.timer === null) {
				return;
			}
			window.clearTimeout(_hd.conditions.timer);
			_hd.conditions.timer = null;
			await _hd.conditions.evaluate();
		},
		evaluate: async function () {
			const items = document.querySelectorAll("[data-conditions]");
			for (let i = 0; i < items.length; i++) {
				const rules = items[i]._hdConditions;
				if (!Array.isArray(rules) || rules.length === 0) {
					continue;
				}
				let show = true;
				for (let r = 0; r < rules.length; r++) {
					const passed = await _hd.conditions.test(rules[r], items[i]);
					if (!passed) {
						show = false;
						break;
					}
				}
				items[i].classList.toggle("hd_hidden", !show);
			}
		},
		test: async function (rule, item) {
			const value = await _hd.conditions.value(rule.field, item);
			const target = rule.value;

			switch (rule.operator) {
				case "empty":
					return _hd.validate.isEmpty(value, "");
				case "not_empty":
					return !_hd.validate.isEmpty(value, "");
				case "contains":
					if (Array.isArray(value)) {
						return value.map(String).indexOf(String(target)) !== -1;
					}
					return String(value).indexOf(String(target)) !== -1;
				case "!=":
					return !_hd.conditions.equals(value, target);
				case ">":
					return parseFloat(value) > parseFloat(target);
				case "<":
					return parseFloat(value) < parseFloat(target);
				case ">=":
					return parseFloat(value) >= parseFloat(target);
				case "<=":
					return parseFloat(value) <= parseFloat(target);
				default:
					return _hd.conditions.equals(value, target);
			}
		},
		equals: function (value, target) {
			if (Array.isArray(value)) {
				return value.map(String).indexOf(String(target)) !== -1;
			}
			if (typeof value === "boolean") {
				return value === (target === true || target === "1" || target === "true");
			}
			return String(value) === String(target);
		},
		// inside a repeater row, a rule naming a sibling resolves to that row first
		value: async function (fieldId, item) {
			let el = null;
			const row = item.closest(".hd_repeater_row");
			if (row) {
				const fields = row.getElementsByClassName("hderp");
				for (let i = 0; i < fields.length; i++) {
					const id = fields[i].getAttribute("id") || "";
					if (id === fieldId || id.split("__").pop() === fieldId) {
						el = fields[i];
						break;
					}
				}
			}
			if (el === null) {
				el = document.getElementById(fieldId);
			}
			if (el === null) {
				return "";
			}
			const type = el.getAttribute("data-type");
			if (!type || !_hd.validate.field[type]) {
				return "";
			}
			// report false, reading a value to test a rule must never mark
			// anything invalid, and a repeater reader would otherwise paint its rows
			const v = await _hd.validate.field[type](el, false);
			return v.value;
		},
	},
	meta: {
		/* Meta boxes
		-- HDFields inputs carry no name attribute, so they never appear in a
		-- form post. The collected values are written into a hidden input
		-- instead, kept in step as fields change rather than at submit time:
		-- the classic editor submits the form, the block editor posts it with
		-- fetch, and only one of those gives us a moment to collect in
		------------------------------------------------------- */
		timer: null,
		init: function (root = document) {
			const boxes = root.querySelectorAll("[data-hd-meta]");
			for (let i = 0; i < boxes.length; i++) {
				_hd.bind(boxes[i], "input", _hd.meta.changed, "meta");
				_hd.bind(boxes[i], "change", _hd.meta.changed, "meta");
				// click as well, or a gallery thumbnail, an image toggle tile and
				// a repeater row added or removed would all go unnoticed
				_hd.bind(boxes[i], "click", _hd.meta.changed, "meta");
			}
			if (boxes.length === 0) {
				return;
			}

			// so a post saved without the box being touched still carries its
			// current values, rather than posting an empty input the server refuses
			_hd.meta.syncAll(false);

			_hd.meta.watchForm();
			_hd.meta.watchEditor();
		},
		// debounced, a collect walks the whole box and this runs on every keystroke
		changed: function () {
			window.clearTimeout(_hd.meta.timer);
			_hd.meta.timer = window.setTimeout(function () {
				_hd.meta.syncAll(false);
			}, 150);
		},
		// writes one box's collected values into the input that posts them
		sync: async function (box, report = false) {
			const id = box.getAttribute("data-hd-meta");
			const input = document.getElementById("hd_meta_value_" + id);
			if (!input) {
				console.error("HDFields: meta box " + id + " has no value input, so it cannot save");
				return true;
			}
			const collected = await _hd.collect(box, report);
			input.value = JSON.stringify(collected.fields);
			return collected.valid;
		},
		// every box in turn and never in parallel, _hd.data.fields is shared
		syncAll: async function (report = false) {
			window.clearTimeout(_hd.meta.timer);
			const boxes = document.querySelectorAll("[data-hd-meta]");
			let valid = true;
			for (let i = 0; i < boxes.length; i++) {
				const ok = await _hd.meta.sync(boxes[i], report);
				if (!ok) {
					valid = false;
				}
			}
			return valid;
		},
		/* Classic editor
		-- The submit is held back until the values have been collected, then
		-- sent on with form.submit(). That never fires a submit event, so the
		-- listeners that already ran on the held back one do not run twice, and
		-- it drops the button that was clicked, so that is carried by hand:
		-- without publish or save WordPress cannot tell Publish from Save Draft
		------------------------------------------------------- */
		watchForm: function () {
			let form = document.getElementById("post");
			if (form === null) {
				form = document.getElementById("edittag"); // a term edit screen
			}
			if (form === null) {
				return; // the block editor, which has no form to submit
			}
			_hd.bind(form, "submit", _hd.meta.submit, "meta");
		},
		submit: function (ev) {
			ev.preventDefault();

			const form = this;
			// read now, the button can be disabled by the time the collect returns
			const submitter = ev.submitter || null;
			const clicked = submitter && submitter.name ? { name: submitter.name, value: submitter.value } : null;

			_hd.meta.syncAll(true).then(
				function (valid) {
					if (!valid) {
						_hd.meta.reveal();
						return;
					}
					_hd.meta.resubmit(form, clicked);
				},
				function (error) {
					// never leave someone with a Publish button that does nothing.
					// The input still holds the last collect that worked
					console.error("HDFields: a meta box could not be collected, so it was submitted as it stood", error);
					_hd.meta.resubmit(form, clicked);
				}
			);
		},
		resubmit: function (form, clicked) {
			if (clicked) {
				const carry = document.createElement("input");
				carry.type = "hidden";
				carry.name = clicked.name;
				carry.value = clicked.value;
				form.appendChild(carry);
			}
			// a field with the id "submit" shadows the method on the form, so go
			// through the prototype rather than through whatever is in the way
			HTMLFormElement.prototype.submit.call(form);
		},
		/* Block editor
		-- The meta box form is posted with fetch rather than submitted, so
		-- there is no submit to hold back. The running sync is what puts the
		-- values in place; this flushes whatever the debounce is still holding
		------------------------------------------------------- */
		watchEditor: function () {
			if (document._hdMetaSubscribed) {
				return;
			}
			if (typeof wp === "undefined" || !wp.data || typeof wp.data.subscribe !== "function") {
				// script.js is registered with no dependencies, so it can be parsed
				// before the editor is. Try once more when everything has run
				if (!document._hdMetaRetry) {
					document._hdMetaRetry = true;
					window.addEventListener("load", function () {
						_hd.meta.watchEditor();
					});
				}
				return;
			}
			document._hdMetaSubscribed = true;

			let wasSaving = false;
			wp.data.subscribe(function () {
				// looked up inside, the store can register after this subscription
				const editor = wp.data.select("core/editor");
				if (!editor || typeof editor.isSavingPost !== "function") {
					return;
				}
				const saving = editor.isSavingPost() && !editor.isAutosavingPost();
				if (saving === wasSaving) {
					return;
				}
				wasSaving = saving;
				if (!saving) {
					return;
				}
				_hd.meta.syncAll(true).then(function (valid) {
					if (valid) {
						return;
					}
					_hd.meta.reveal();
					_hd.meta.notice();
				});
			});
		},
		// the block editor renders the meta box response out of sight, so a save
		// the server is going to refuse has to say so here
		notice: function () {
			if (typeof wp === "undefined" || !wp.data || typeof wp.data.dispatch !== "function") {
				return;
			}
			const notices = wp.data.dispatch("core/notices");
			if (!notices || typeof notices.createErrorNotice !== "function") {
				return;
			}
			notices.createErrorNotice(_hd.i18n.metaInvalid, {
				id: "hdfields_meta_invalid",
				isDismissible: true,
			});
		},
		// opens whatever is hiding the first invalid field
		reveal: function () {
			const errors = document.getElementsByClassName("hd_error");
			if (errors.length === 0) {
				return;
			}
			for (let i = 0; i < errors.length; i++) {
				const row = errors[i].closest(".hd_repeater_row_collapsed");
				if (row) {
					_hd.repeater.expand(row);
				}
			}

			const first = errors[0];
			const postbox = first.closest(".postbox");
			if (postbox && postbox.classList.contains("closed")) {
				postbox.classList.remove("closed"); // a collapsed meta box hides its field
			}

			const section = first.closest(".hd_tab_content_section");
			if (section) {
				const id = (section.getAttribute("id") || "").replace("hd_tab_content_", "");
				const tab = document.querySelector('.hd_tab_nav_item[data-id = "' + id + '"]');
				if (tab) {
					tab.click();
				}
			}

			_hd.validate.scrollTo(first);
		},
	},
	saveLocal: async function (wrapper) {
		_hd.options.wrapper = wrapper;
		return await _hd.validate.init();
	},
	/* Collect without posting
	-- Hands back both the validity and the values, so a caller does not have to
	-- read the shared _hd.data.fields back out afterwards. Unlike saveLocal it
	-- leaves _hd.options.wrapper alone, so one form cannot redirect another
	------------------------------------------------------- */
	collect: async function (wrapper, report = false) {
		const valid = await _hd.validate.init(wrapper, report);
		return {
			valid: valid,
			fields: _hd.data.fields,
		};
	},
	save: async function (ev, wrapper = null) {
		if (this.classList.contains("disabled")) {
			return;
		}
		this.classList.add("disabled");
		let label = this.innerHTML;
		// stashed for _hd.ajax, which only ever sees "..." by the time it runs.
		// Once, so a click landing during the saved confirmation cannot make
		// "Saved" the label the button goes back to
		if (this._hdLabel === undefined) {
			this._hdLabel = label;
		}
		this.innerHTML = "...";
		let action = this.getAttribute("data-action");

		if (wrapper === null && this.getAttribute("data-wrapper")) {
			if (wrapper === null) {
				_hd.options.wrapper = document.getElementById(this.getAttribute("data-wrapper"));
			} else {
				_hd.options.wrapper = wrapper;
			}
		}

		let valid = await _hd.validate.init();
		if (!valid) {
			this.innerHTML = label;
			this.classList.remove("disabled");

			// find the first invalid. Scoped to the form being saved, so a page
			// carrying more than one does not answer with another form's field
			const scope = _hd.options.wrapper || document;
			let firstInvalid = scope.getElementsByClassName("hd_error");
			if (firstInvalid.length > 0) {
				// a collapsed row still validates, so open the ones hiding a field
				for (let i = 0; i < firstInvalid.length; i++) {
					const row = firstInvalid[i].closest(".hd_repeater_row_collapsed");
					if (row) {
						_hd.repeater.expand(row);
					}
				}

				// document order, so this is the first one on the way down the form
				firstInvalid = firstInvalid[0];
				let tab = firstInvalid.getAttribute("data-tab");
				if (tab) {
					let tabEl = document.querySelector('.hd_tab_nav_item[data-id = "' + tab + '"]');
					if (tabEl) {
						tabEl.click();
					}
				}

				// nothing says what is wrong any more, so the field itself has to
				// be what somebody is looking at when the save comes back
				_hd.validate.scrollTo(firstInvalid);
			}
		} else {
			await _hd.ajax(action, _hd.data.fields, this);
		}
	},
	validate: {
		/* Collect and check
		-- wrapper defaults to _hd.options.wrapper, which is what the save button
		-- sets. Pass report false to collect without painting anything, so a
		-- background sync does not flash "required" at someone still typing
		------------------------------------------------------- */
		init: async function (wrapper = null, report = true) {
			if (wrapper === null) {
				wrapper = _hd.options.wrapper;
			}
			// what is hidden is read off the classes, so any pending evaluation
			// has to have landed before anything is collected
			await _hd.conditions.flush();
			// built locally and assigned at the end, so a collect that is still
			// running cannot leave a half filled set on _hd.data.fields
			const collected = {};
			let valid = true;
			let fields = wrapper.getElementsByClassName("hderp");
			for (let i = 0; i < fields.length; i++) {
				// a repeater collects its own subfields, they must not be collected twice
				if (fields[i].closest(".hd_repeater_row")) {
					continue;
				}

				let type = fields[i].getAttribute("data-type");
				if (!_hd.validate.field[type]) {
					// carry on rather than abandoning the whole save with no message
					console.error("HDFields: field type " + type + " has no validation function, so it was skipped");
					continue;
				}

				// a field hidden by conditional logic still submits its value,
				// but it cannot block the save
				const hidden = fields[i].closest(".hd_hidden") !== null;

				let v = await _hd.validate.field[type](fields[i], report);
				if (!hidden) {
					v = await _hd.validate.required(fields[i], v, type);
				}

				if (!v.status && !hidden) {
					valid = false;
					if (report) {
						fields[i].classList.add("hd_error");
					}
				} else if (report) {
					fields[i].classList.remove("hd_error");
				}

				v.id = fields[i].getAttribute("id");

				v.type = type;
				collected[v.id] = {
					id: v.id,
					type: v.type,
					value: v.value,
					// carried so the server knows a required field was out of
					// sight when this was collected. It does not evaluate the rules itself
					hidden: hidden,
					// for a caller reading these values rather than posting them.
					// NOTE: a hidden field skips the required check above, so this
					// says its format was acceptable and nothing more
					valid: v.status,
				};
			}
			_hd.data.fields = collected;
			return valid;
		},
		/* Bring an invalid field into view
		-- Call it after whatever tab, meta box or repeater row was hiding the
		-- field has been opened. The scroll waits a frame so it is measured
		-- against the layout that opening produced, not the one before it. The
		-- label goes with it where there is a wrapper to scroll instead
		------------------------------------------------------- */
		scrollTo: function (el) {
			if (!el || typeof el.scrollIntoView !== "function") {
				return;
			}
			const target = el.closest(".hd_input_item") || el;
			window.requestAnimationFrame(function () {
				target.scrollIntoView({ behavior: "smooth", block: "center" });
			});
		},
		/* Empty
		-- "" is not the only empty. Checkbox sends ["hd_null"], gallery and
		-- search_list send [], image sends 0, and toggle sends a boolean
		------------------------------------------------------- */
		isEmpty: function (value, type) {
			if (type === "image") {
				return !value || parseInt(value, 10) === 0;
			}
			if (type === "toggle") {
				return value !== true;
			}
			if (Array.isArray(value)) {
				return value.filter((item) => item !== "hd_null").length === 0;
			}
			return value === "" || value === null || value === undefined;
		},
		required: async function (el, v, type = "") {
			let required = el.getAttribute("data-required");
			if (required !== "required") {
				return v;
			}
			// an empty password means "unchanged", not "cleared"
			if (type === "password" && el.getAttribute("data-has-value") === "1") {
				return v;
			}
			if (_hd.validate.isEmpty(v.value, type)) {
				v.status = false;
			}
			return v;
		},
		field: {
			text: async function (field) {
				let v = {
					value: field.value,
					status: true,
				};
				return v;
			},
			hidden: async function (field) {
				let v = {
					value: field.value,
					status: true,
				};
				return v;
			},
			tel: async function (field) {
				let v = {
					value: field.value,
					status: true,
				};
				return v;
			},
			password: async function (field) {
				let v = {
					value: field.value,
					status: true,
				};
				return v;
			},
			textarea: async function (field) {
				let v = {
					value: field.value,
					status: true,
				};
				return v;
			},
			textarea_code: async function (field) {
				// CodeMirror keeps its own buffer, the textarea is stale until saved back
				if (field._hdCodeEditor && field._hdCodeEditor.codemirror) {
					field._hdCodeEditor.codemirror.save();
				}
				let v = {
					value: field.value,
					status: true,
				};
				return v;
			},
			email: async function (field) {
				let v = {
					value: field.value,
					status: await isEmail(field.value),
				};
				if (!v.status) {
					v.message = _hd.i18n.invalidEmail;
				}
				return v;

				async function isEmail(email) {
					if (email == "") {
						return true;
					}
					let re = /^(([^<>()\[\]\\.,;:\s@"]+(\.[^<>()\[\]\\.,;:\s@"]+)*)|(".+"))@((\[[0-9]{1,3}\.[0-9]{1,3}\.[0-9]{1,3}\.[0-9]{1,3}\])|(([a-zA-Z\-0-9]+\.)+[a-zA-Z]{2,}))$/;
					return re.test(String(email).toLowerCase());
				}
			},
			website: async function (field) {
				let v = {
					value: field.value,
					status: await isWebsite(field.value),
				};
				if (!v.status) {
					v.message = _hd.i18n.invalidWebsite;
				}
				return v;

				async function isWebsite(website = "") {
					if (website === "localhost" || website === "") {
						return true;
					}
					try {
						website = new URL(website);
						return true;
					} catch (error) {
						return false;
					}
				}
			},
			integer: async function (field) {
				let v = {
					value: field.value,
					status: true,
				};
				if (v.value !== "") {
					v.value = parseInt(field.value);
				}
				return v;
			},
			float: async function (field) {
				let v = {
					value: field.value,
					status: true,
				};
				if (v.value !== "") {
					v.value = parseFloat(field.value);
				}
				return v;
			},
			range: async function (field) {
				let v = {
					value: field.value,
					status: true,
				};
				if (v.value !== "") {
					v.value = parseFloat(field.value);
				}
				return v;
			},
			currency: async function (field) {
				let v = {
					value: field.value,
					status: true,
				};
				if (v.value !== "") {
					v.value = parseFloat(field.value).toFixed(2);
				}
				return v;
			},
			colour: async function (field) {
				let v = {
					value: field.value,
					status: true,
				};
				return v;
			},
			image: async function (field) {
				let v = {
					value: parseInt(field.getAttribute("data-value")),
					status: true,
				};
				if (isNaN(v.value)) {
					v.value = 0;
				}
				return v;
			},
			gallery: async function (field) {
				let v = {
					value: [],
					status: true,
				};

				const content = field.nextElementSibling;
				if (!content) {
					return v;
				}
				let items = content.getElementsByClassName("hd_gallery_image");
				for (let i = 0; i < items.length; i++) {
					v.value.push(parseInt(items[i].getAttribute("data-value")));
				}

				return v;
			},
			select: async function (field) {
				let v = {
					value: field.value,
					status: true,
				};
				return v;
			},
			radio: async function (field) {
				let v = {
					value: "",
					status: false,
				};

				let data = "";
				let radios = field.getElementsByClassName("hd_radio_input");
				for (let i = 0; i < radios.length; i++) {
					if (radios[i].checked) {
						data = radios[i].value;
						break;
					}
				}

				if (data.length === 0) {
					data = "hd_null"; // allow for overwriting of default if saved as null
				}

				v = {
					value: data,
					status: true,
				};
				return v;
			},
			toggle: async function (field) {
				const input = field.getElementsByClassName("hd_toggle_input")[0];
				let v = {
					value: input ? input.checked : false,
					status: true,
				};
				return v;
			},
			image_toggle: async function (field) {
				let v = {
					value: [],
					status: true,
				};

				// a toggle defined with no children has no items wrapper to read
				const wrapper = field.getElementsByClassName("hd_image_toggle_items")[0];
				if (!wrapper) {
					return v;
				}
				const items = wrapper.getElementsByClassName("active");
				for (let i = 0; i < items.length; i++) {
					v.value.push(items[i].getAttribute("data-id"));
				}

				return v;
			},
			checkbox: async function (field) {
				let v = {
					value: "",
					status: false,
				};
				let data = [];
				let checkboxes = field.getElementsByClassName("hd_check_input");
				for (let i = 0; i < checkboxes.length; i++) {
					if (checkboxes[i].checked) {
						data.push(checkboxes[i].value);
					}
				}

				// if user selects nothing we don't want field `default` to override that
				if (data.length === 0) {
					data = ["hd_null"];
				}

				v = {
					value: data,
					status: true,
				};
				return v;
			},
			date: async function (field) {
				let v = {
					value: field.value,
					status: true,
				};
				return v;
			},
			time: async function (field) {
				let v = {
					value: field.value,
					status: true,
				};
				return v;
			},
			datetime: async function (field) {
				let v = {
					value: field.value,
					status: true,
				};
				return v;
			},
			editor: async function (field) {
				// TinyMCE is absent on a page that has not loaded it, and until it
				// has the textarea is still the one holding the value
				if (typeof tinyMCE !== "undefined") {
					await tinyMCE.triggerSave();
				}
				let v = {
					value: field.value,
					status: true,
				};
				return v;
			},
			search_list: async function (field) {
				let v = {
					value: [],
					status: true,
				};

				const items = field.getElementsByClassName("hd_search_list_item");
				for (let i = 0; i < items.length; i++) {
					// only parse what is actually a post id, so a list of country
					// codes or slugs does not come through as NaN
					const raw = items[i].getAttribute("data-value");
					v.value.push(/^\d+$/.test(raw) ? parseInt(raw, 10) : raw);
				}

				return v;
			},
			repeater: async function (field, report = true) {
				let v = {
					value: [],
					status: true,
				};

				const rows = field.getElementsByClassName("hd_repeater_row");
				for (let r = 0; r < rows.length; r++) {
					const row = {};
					const sub = rows[r].getElementsByClassName("hderp");
					for (let i = 0; i < sub.length; i++) {
						const type = sub[i].getAttribute("data-type");
						if (!_hd.validate.field[type]) {
							console.error("HDFields: field type " + type + " has no validation function, so it was skipped");
							continue;
						}
						const hidden = sub[i].closest(".hd_hidden") !== null;

						let sv = await _hd.validate.field[type](sub[i], report);
						if (!hidden) {
							sv = await _hd.validate.required(sub[i], sv, type);
						}
						if (!sv.status && !hidden) {
							v.status = false;
							if (report) {
								sub[i].classList.add("hd_error");
							}
						} else if (report) {
							sub[i].classList.remove("hd_error");
						}

						// parentId__rowIndex__childId, the host only wants childId back
						const id = sub[i].getAttribute("id") || "";
						row[id.split("__").pop()] = sv.value;
					}
					v.value.push(row);
				}

				return v;
			},
		},
	},
	ajax: async function (action = "", data, el = null, callback = null) {
		if (action == "") {
			console.warn("HD.ajax: No action was provided");
			return;
		}
		let label = "";
		if (el !== null) {
			// the resting label. _hd.save stashes the markup before it writes
			// "...", so a button carrying an icon gets its icon back rather
			// than being flattened to the bare data-label text
			if (el._hdLabel !== undefined) {
				label = el._hdLabel;
			} else if (el.getAttribute("data-label")) {
				label = el.getAttribute("data-label");
			} else {
				label = el.innerHTML;
			}
			el.classList.add("disabled");
			el.innerText = "...";
		}

		const formdata = new FormData();
		formdata.append("action", action);
		formdata.append("data", JSON.stringify(data));

		const nonce = document.getElementById("hd_wpnonce").value;
		formdata.append("HD_NONCE", nonce);
		let res = await fetch(ajaxurl, {
			method: "POST",
			credentials: "same-origin",
			body: formdata,
		});

		// a PHP notice, warning or fatal is written into the response body ahead
		// of the JSON, so parsing it throws. Left unhandled that rejection is
		// swallowed and the button sits on "..." forever, reporting nothing.
		const body = await res.text();
		try {
			res = JSON.parse(body);
		} catch (e) {
			if (el !== null) {
				el.classList.remove("disabled");
				el.innerHTML = label;
			}
			console.error("HDFields: the server did not return JSON for action " + action);
			console.error(body);
			_hd.error.show({ message: _hd.i18n.badResponse });
			return;
		}

		if (res.status !== "success") {
			if (el !== null) {
				el.classList.remove("disabled");
				el.innerHTML = label;
			}
			console.error(res);
			console.log("Failed running action " + action);
			_hd.error.show(res);
			return;
		}

		if (el !== null) {
			el.classList.remove("disabled");
			_hd.saved(el, label);
		}

		console.log(res);

		if (res.action && res.action != "") {
			console.log("Running action " + res.action.name);
			console.log(res);
			let f = res.action.name;
			f = getF(f);

			// we will limit to only three parameters for brevity
			let args = [];
			if (res.action.data) {
				args.push(res.action.data);
			}
			if (res.action.data2) {
				args.push(res.action.data2);
			}
			if (res.action.data3) {
				args.push(res.action.data3);
			}

			f(...args); // run the custom action

			function getF(f) {
				let scope = window;
				let scopeSplit = f.split(".");
				for (let i = 0; i < scopeSplit.length - 1; i++) {
					scope = scope[scopeSplit[i]];
					if (scope == undefined) {
						return;
					}
				}
				return scope[scopeSplit[scopeSplit.length - 1]];
			}
		}
	},
	/* Saved confirmation
	-- a save that works looks exactly like a save that never fired: the label
	-- goes straight back to "Save". So the button reports in place for a
	-- moment, then restores itself, and is never left claiming a save that has
	-- since gone stale
	------------------------------------------------------- */
	saved: function (el, label) {
		// textContent, the string is translated and must not be parsed as HTML
		el.textContent = _hd.i18n.saved;
		el.classList.add("hd_saved");
		// a colour change announces nothing on its own
		el.setAttribute("aria-live", "polite");

		// a second save inside the window restarts it rather than letting the
		// first timer restore the label mid way through the second save
		clearTimeout(el._hdSavedTimer);
		el._hdSavedTimer = setTimeout(function () {
			el.classList.remove("hd_saved");
			el.removeAttribute("aria-live");
			el.innerHTML = label;
		}, 2000);
	},
	error: {
		show: function (res) {
			const el = document.getElementById("hdfields_error_log");
			if (el === null) {
				return;
			}
			// textContent, not innerHTML: the message can carry submitted values.
			// some callers report the reason on "html" instead, and this only
			// ever runs on a failure, so there is no view markup to leak here
			el.textContent = res.message || res.html || "An unknown error occurred.";
			el.classList.add("active");

			setTimeout(function () {
				el.classList.remove("active");
			}, 6000);
		},
	},
};

// a button group is a radio group wearing different CSS
_hd.validate.field.button_group = _hd.validate.field.radio;

// _hd_fields::register_assets() localizes the translated strings, and the ajax
// url for the front end, where WordPress does not define the admin global
if (typeof _hd_l10n !== "undefined") {
	Object.assign(_hd.i18n, _hd_l10n);
	if (typeof ajaxurl === "undefined" && _hd_l10n.ajaxurl) {
		window.ajaxurl = _hd_l10n.ajaxurl;
	}
}

_hd.init();
