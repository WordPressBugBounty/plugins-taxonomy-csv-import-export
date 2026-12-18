/* Register Taxonomy form: automatic names, live preview, post type search and the "still needed" bar.
   Saving, editing and deleting stay in assets/dev-js/ajax.js. Both files start on jQuery ready, so
   its handlers are attached first and run first. */
jQuery(() => {
	const form = document.getElementById('taxocsie-register-card');
	const text = window.taxocsieRegister;
	if (!form || !text) {
		return;
	}

	const byId = (id) => document.getElementById(id);
	const plural = byId('reg-label');
	const singular = byId('reg-singular');
	const slug = byId('reg-slug');
	const more = byId('taxocsie-reg-more');
	const submit = byId('taxocsie-reg-submit');
	const status = byId('taxocsie-reg-status');
	const search = byId('taxocsie-reg-type-search');
	const chips = Array.from(form.querySelectorAll('.taxocsie-ui-chip'));
	const preview = (name) => form.querySelector(`[data-reg-preview="${name}"]`);

	// Values typed by hand are never replaced by the automatic ones.
	let ownSingular = false;
	let ownSlug = null;

	const sameInPlural = ['series', 'species', 'news'];
	const endsInIe = ['movies', 'cookies', 'zombies', 'rookies', 'selfies', 'calories', 'ties', 'pies'];

	/** English only: other languages keep the plural until the user types a singular name. */
	const toSingular = (value) => {
		if (!text.english) {
			return value;
		}
		const last = value.split(' ').pop().toLowerCase();
		if (sameInPlural.includes(last)) {
			return value;
		}
		if (endsInIe.includes(last)) {
			return value.slice(0, -1);
		}
		if (/[^aeiou]ies$/i.test(value)) {
			return `${value.slice(0, -3)}y`;
		}
		if (/(ss|x|z|ch|sh)es$/i.test(value)) {
			return value.slice(0, -2);
		}
		return /[^suio]s$/i.test(value) ? value.slice(0, -1) : value;
	};

	const refresh = () => {
		const label = plural.value.trim();
		const one = singular.value.trim() || label;
		const types = chips.filter((chip) => chip.querySelector('input').checked)
			.map((chip) => chip.textContent.trim());
		const nested = form.querySelector('input[name="reg-type"]:checked')?.value === '1';

		preview('label').textContent = label || text.sampleLabel;
		preview('add').textContent = text.addNew.replace('%s', one || text.sampleSingular);
		preview('tags').hidden = nested;
		preview('tree').hidden = !nested;
		preview('slug').textContent = slug.value.trim() || '—';
		preview('types').textContent = types.join(', ') || text.noTypes;

		let missing = '';
		if (!label) {
			missing = types.length ? text.needName : text.needBoth;
		} else if (!slug.value.trim()) {
			// For example a name written in Bengali: no slug can be made from it.
			missing = text.needSlug;
			more.open = true;
		} else if (!types.length) {
			missing = text.needTypes;
		}
		status.textContent = missing || text.ready;
		submit.disabled = '' !== missing;
	};

	const filterTypes = () => {
		const query = search.value.trim().toLowerCase();
		chips.forEach((chip) => {
			const name = `${chip.textContent} ${chip.querySelector('input').value}`.toLowerCase();
			chip.hidden = !name.includes(query);
		});
		form.querySelectorAll('.taxocsie-reg__group').forEach((group) => {
			group.hidden = !group.querySelector('.taxocsie-ui-chip:not([hidden])');
		});
		byId('taxocsie-reg-no-types').hidden = chips.some((chip) => !chip.hidden);
	};

	plural.addEventListener('input', () => {
		if (null !== ownSlug) {
			slug.value = ownSlug;
		}
		if (!ownSingular) {
			singular.value = toSingular(plural.value.trim());
		}
	});
	singular.addEventListener('input', () => {
		ownSingular = '' !== singular.value.trim();
	});
	slug.addEventListener('input', () => {
		ownSlug = slug.value.trim() ? slug.value : null;
	});
	search.addEventListener('input', filterTypes);
	form.addEventListener('input', refresh);
	form.addEventListener('change', refresh);

	// ajax.js clears or fills the fields and then shows or hides the form.
	const sync = () => {
		const editing = '' !== plural.value.trim();
		ownSingular = editing;
		ownSlug = editing && slug.value ? slug.value : null;
		more.open = editing;
		search.value = '';
		filterTypes();
		refresh();
	};
	new MutationObserver(sync).observe(form, { attributes: true, attributeFilter: ['hidden'] });

	// A failed save enables the button again; keep it in step with the fields.
	jQuery(document).on('ajaxComplete', refresh);
	sync();
});
