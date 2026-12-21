/**
 * js/submissionsList.js
 *
 * EducativeGate badge on the OJS 3.3 submissions list (dashboard). The list
 * is a Vue component without a hook, so this script watches the page,
 * reads the submission ids shown (.listPanel__item--submission__id), asks
 * the plugin for their latest EducativeGate status in one request, and adds
 * a small badge next to each title. Configuration: window.educativeGateList
 * = {url, title, badge: {status: label}}.
 */
(function () {
	var cfg = window.educativeGateList;
	if (!cfg || !window.MutationObserver || !document.querySelectorAll) {
		return;
	}
	var classes = {
		pass: 'pkpBadge pkpBadge--isSuccess',
		revise: 'pkpBadge educativegate-badge--revise',
		fail: 'pkpBadge pkpBadge--isWarnable'
	};
	var known = {};      // id => {status, label} or null (no report)
	var asked = {};      // ids already requested
	var timer = null;

	function attach(item, id) {
		var s = known[id];
		if (!s || item.querySelector('.educativegate-listbadge')) {
			return;
		}
		var badge = document.createElement('span');
		badge.className = 'educativegate-listbadge ' + (classes[s.status] || 'pkpBadge');
		badge.textContent = 'EducativeGate · ' + s.label;
		badge.title = cfg.title || '';
		var target = item.querySelector('.listPanel__itemTitle') || item.querySelector('.listPanel__itemIdentity');
		if (target) {
			target.appendChild(badge);
		}
	}

	function request(ids) {
		var xhr = new XMLHttpRequest();
		xhr.open('GET', cfg.url + (cfg.url.indexOf('?') < 0 ? '?' : '&') + 'ids=' + ids.join(','));
		xhr.setRequestHeader('Accept', 'application/json');
		xhr.onload = function () {
			var data = {};
			try {
				var r = JSON.parse(xhr.responseText);
				data = (r && r.status && r.content) || {};
			} catch (e) {
				data = {};
			}
			ids.forEach(function (id) {
				known[id] = data[id] || null;
			});
			scan();
		};
		xhr.send();
	}

	function scan() {
		var missing = [];
		var nodes = document.querySelectorAll('.listPanel__item--submission__id');
		for (var i = 0; i < nodes.length; i++) {
			var id = parseInt((nodes[i].textContent || '').trim(), 10);
			var item = nodes[i].closest ? nodes[i].closest('.listPanel__item--submission') : null;
			if (!id || !item) {
				continue;
			}
			if (Object.prototype.hasOwnProperty.call(known, id)) {
				attach(item, id);
			} else if (!asked[id]) {
				asked[id] = true;
				missing.push(id);
			}
		}
		// At most 100 ids per request.
		while (missing.length) {
			request(missing.splice(0, 100));
		}
	}

	new MutationObserver(function () {
		clearTimeout(timer);
		timer = setTimeout(scan, 250);
	}).observe(document.body, {childList: true, subtree: true});
	scan();
})();
