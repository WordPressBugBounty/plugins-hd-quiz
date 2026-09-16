export const self = async function (action = "", data = {}) {
	let url = await createUrl(action, data);
	let admin_ajax = null;
	if (ajaxurl) {
		admin_ajax = ajaxurl;
	}
	if (ajaxurl === null) {
		console.error("No ajax url found");
		return;
	}

	const formdata = new FormData();
	formdata.append("action", action);

	for (const [key, value] of Object.entries(data)) {
		formdata.append(key, value);
	}
	const nonce = document.getElementById("hd_wpnonce").value;
	formdata.append("HD_NONCE", nonce);
	let res = await fetch(admin_ajax, {
		method: "POST",
		credentials: "same-origin",
		body: formdata,
	});

	// a PHP notice, warning or fatal lands in the body ahead of the JSON, so
	// parsing throws. Unhandled, that leaves the loading spinner turning forever
	// with nothing to go on, so report it and hand back renderable markup.
	const body = await res.text();
	try {
		res = JSON.parse(body);
	} catch (e) {
		console.error("HD Quiz: the server did not return JSON for action " + action);
		console.error(body);
		const loader = document.getElementById("hdq_loading");
		if (loader) {
			loader.classList.remove("active");
		}
		return {
			status: "fail",
			html: `<p id = "hdq_about">HD Quiz could not load this view because the server returned an unexpected response. Check the browser console and your PHP error log for the underlying error.</p>`,
		};
	}
	return res;

	async function createUrl(action, data) {
		let url = "";
		for (const k in data) {
			url += "&" + k + "=" + data[k];
		}
		return `action=${action}` + url;
	}

	function create_error_message(data) {
		console.log(data);
	}
};
