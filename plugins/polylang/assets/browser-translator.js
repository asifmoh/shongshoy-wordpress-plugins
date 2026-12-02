(function () {
	'use strict';

	var config = window.ShongshoyPolylangBrowserTranslator;
	var root = document.querySelector('[data-ss-pll-translator]');
	if (!config || !root) {
		return;
	}

	var target = root.querySelector('[data-ss-pll-target]');
	var provider = root.querySelector('[data-ss-pll-provider]');
	var resumeButton = root.querySelector('[data-ss-pll-resume]');
	var checkButton = root.querySelector('[data-ss-pll-check]');
	var translateButton = root.querySelector('[data-ss-pll-translate]');
	var cancelButton = root.querySelector('[data-ss-pll-cancel]');
	var createButton = root.querySelector('[data-ss-pll-create]');
	var status = root.querySelector('[data-ss-pll-status]');
	var progress = root.querySelector('[data-ss-pll-progress]');
	var preview = root.querySelector('[data-ss-pll-preview]');
	var title = root.querySelector('[data-ss-pll-title]');
	var excerpt = root.querySelector('[data-ss-pll-excerpt]');
	var content = root.querySelector('[data-ss-pll-content]');
	var quality = root.querySelector('[data-ss-pll-quality]');
	var scopes = root.querySelectorAll ? Array.prototype.slice.call(root.querySelectorAll('[data-ss-pll-scope]')) : [];
	var state = {
		busy: false,
		cancelled: false,
		payload: null,
		translator: null,
		languagePair: '',
		qualityBlocked: false,
		checkpoint: null,
		controller: null
	};

	if (!target || !checkButton || !translateButton || !cancelButton || !createButton || !title || !excerpt || !content) {
		return;
	}

	function setStatus(message, type) {
		status.textContent = message || '';
		status.className = 'ss-pll-translator__status';
		if (type) {
			status.classList.add('is-' + type);
		}
	}

	function setProgress(value, visible) {
		progress.hidden = !visible;
		progress.value = Math.max(0, Math.min(100, Number(value) || 0));
	}

	function setBusy(busy, cancellable) {
		state.busy = busy;
		target.disabled = busy;
		if (provider) provider.disabled = busy;
		if (resumeButton) { resumeButton.disabled = busy; resumeButton.hidden = busy || !state.checkpoint; }
		checkButton.disabled = busy;
		translateButton.disabled = busy;
		createButton.disabled = busy || state.qualityBlocked;
		cancelButton.hidden = !busy || !cancellable;
		scopes.forEach(function (scope) {
			scope.disabled = busy;
		});
	}

	function errorMessage(error) {
		return error && error.message ? error.message : config.strings.genericError;
	}

	async function request(action, values) {
		var body = new FormData();
		body.append('action', action);
		body.append('nonce', config.nonce);
		body.append('post_id', String(config.postId));
		body.append('provider', provider ? provider.value : (config.provider || 'browser'));
		Object.keys(values || {}).forEach(function (key) {
			body.append(key, values[key]);
		});

		var controller = typeof AbortController === 'function' ? new AbortController() : null;
		state.controller = controller;
		var timer = setTimeout(function () { if (controller) controller.abort(); }, 28000);
		try {
		var response = await window.fetch(config.ajaxUrl, {
			method: 'POST',
			credentials: 'same-origin',
			body: body,
			signal: controller ? controller.signal : undefined
		});
		if (response.headers && !/^application\/json(?:\s*;|$)/i.test(response.headers.get('content-type') || '')) { throw new Error(config.strings.genericError); }
		var result;
		try {
			result = await response.json();
		} catch (error) {
			throw new Error(config.strings.genericError);
		}

		if (!response.ok || !result || !result.success) {
			throw new Error(result && result.data && result.data.message ? result.data.message : config.strings.genericError);
		}
		return result.data;
		} catch (error) {
			if (error && error.name === 'AbortError') { throw new Error(state.cancelled ? config.strings.cancelled : 'The translation request timed out. Resume in this editor tab.'); }
			throw error;
		} finally { clearTimeout(timer); if (state.controller === controller) state.controller = null; }
	}

	async function loadSource() {
		setStatus(config.strings.loading, 'working');
		state.payload = await request('shongshoy_polylang_browser_translation_source', {
			target_lang: target.value
		});
		return state.payload;
	}

	function profileFor(payload) {
		var profile = payload && payload.profile ? payload.profile : {};
		return {
			preserveArabic: profile.preserveArabic !== false,
			translateCitationText: profile.translateCitationText !== false,
			translateInlineGlossary: profile.translateInlineGlossary === true,
			shortcodeTags: Array.isArray(profile.shortcodeTags) ? profile.shortcodeTags : [],
			blockCriticalErrors: profile.blockCriticalErrors !== false,
			warnBengaliResidue: profile.warnBengaliResidue !== false,
			warnMalformedEnglish: profile.warnMalformedEnglish !== false,
			chunkSize: payload && payload.provider === 'cloudflare' ? Math.max(80, Math.min(300, Number(payload.cloud && payload.cloud.chunkSize) || 240)) : Math.max(400, Math.min(1800, Number(profile.chunkSize) || 1200)),
			provider: payload && payload.provider || 'browser',
			glossary: Array.isArray(profile.glossary) ? profile.glossary : [],
			protectedTerms: Array.isArray(profile.protectedTerms) ? profile.protectedTerms : [],
			sourcePrimaryLanguage: profile.sourcePrimaryLanguage || '',
			targetPrimaryLanguage: profile.targetPrimaryLanguage || ''
		};
	}

	function availabilityState(value) {
		if (value === 'readily') {
			return 'available';
		}
		if (value === 'after-download') {
			return 'downloadable';
		}
		if (value === 'no') {
			return 'unavailable';
		}
		return value;
	}

	async function checkAvailability(payload) {
		if (payload.provider === 'cloudflare') {
			if (!payload.cloud || !payload.cloud.configured) throw new Error('Cloudflare translation is not configured. Save the Worker URL and secret in translation settings.');
			await request('shongshoy_polylang_cloud_translation_support', {target_lang:target.value,source_signature:payload.sourceSignature,connection_revision:payload.cloud.revision});
			setStatus('Cloudflare translation Worker is ready.', 'success'); return 'available';
		}
		if (!('Translator' in window) || typeof window.Translator.availability !== 'function') {
			throw new Error(config.strings.unsupported);
		}

		setStatus(config.strings.checking, 'working');
		var availability = availabilityState(await window.Translator.availability({
			sourceLanguage: payload.sourceLanguage,
			targetLanguage: payload.targetLanguage
		}));
		if (availability === 'unavailable') {
			throw new Error(config.strings.unavailable);
		}
		if (availability === 'downloadable' || availability === 'downloading') {
			setStatus(config.strings.download, 'notice');
		} else {
			setStatus(config.strings.ready, 'success');
		}
		return availability;
	}

	function destroyTranslator() {
		if (state.translator && typeof state.translator.destroy === 'function') {
			state.translator.destroy();
		}
		state.translator = null;
		state.languagePair = '';
	}

	async function getTranslator(payload) {
		var pair = [payload.sourceLanguage, payload.targetLanguage, payload.provider || 'browser', payload.sourceSignature, payload.cloud && payload.cloud.revision].join('|');
		if (state.translator && state.languagePair === pair) {
			return state.translator;
		}

		destroyTranslator();
		await checkAvailability(payload);
		if (payload.provider === 'cloudflare') {
			state.translator = {translate:async function (text) {
				if (state.cancelled) throw new Error(config.strings.cancelled);
				var result = await request('shongshoy_polylang_cloud_translation_chunk', {target_lang:target.value,source_signature:payload.sourceSignature,connection_revision:payload.cloud.revision,text:text});
				return result.translatedText;
			}};
			state.languagePair = pair; return state.translator;
		}
		state.translator = await window.Translator.create({
			sourceLanguage: payload.sourceLanguage,
			targetLanguage: payload.targetLanguage,
			monitor: function (monitor) {
				monitor.addEventListener('downloadprogress', function (event) {
					setStatus(config.strings.download, 'notice');
					setProgress(Math.round((event.loaded || 0) * 100), true);
				});
			}
		});
		state.languagePair = pair;
		setProgress(0, false);
		setStatus(config.strings.ready, 'success');
		return state.translator;
	}

	function hasLetters(value) {
		return /[A-Za-z\u0980-\u09FF\u0900-\u097F\u00C0-\u024F\u0370-\u052F\u0600-\u06FF]/.test(value);
	}

	function hasBengali(value) {
		return /[\u0980-\u09FF]/.test(value || '');
	}

	function splitText(value, limit) {
		var pieces = [];
		var remaining = value;
		while (remaining.length > limit) {
			var sample = remaining.slice(0, limit + 1);
			var cut = -1;
			['\n\n', '\n', '। ', '? ', '! ', '. ', '; ', ': ', ', ', ' '].forEach(function (boundary) {
				var found = sample.lastIndexOf(boundary);
				if (found > Math.floor(limit * 0.55)) {
					cut = Math.max(cut, found + boundary.length);
				}
			});
			if (cut < 1) {
				cut = limit;
			}
			cut = Math.min(cut, limit);
			if (cut > 0 && /[\uD800-\uDBFF]/.test(remaining.charAt(cut - 1))) {
				cut -= 1;
			}
			pieces.push(remaining.slice(0, cut));
			remaining = remaining.slice(cut);
		}
		if (remaining) {
			pieces.push(remaining);
		}
		return pieces.length ? pieces : [''];
	}

	function shortcodePattern(profile) {
		var tags = (profile.shortcodeTags || []).filter(function (tag) {
			return typeof tag === 'string' && tag && ! /[<>&/\[\]\x00-\x20=]/.test(tag);
		}).map(function (tag) { return tag.replace(/[.*+?^${}()|[\]\\]/g, '\\$&'); });
		var registered = tags.length ? '\\[\\/?(?:' + tags.join('|') + ')(?=[\\s\\]\\/])[^\\]\\r\\n]*\\]|' : '';
		return registered + '\\[\\/[A-Za-z_][A-Za-z0-9_-]*[ \\t]*\\]|\\[\\/?[A-Za-z_][A-Za-z0-9_-]*[ \\t]+[A-Za-z_][A-Za-z0-9_-]*[ \\t]*=[^\\]\\r\\n]*\\]';
	}

	function markupPattern(profile, includeFootnotes) {
		var footnote = includeFootnotes ? (profile.translateCitationText ? '|\\(\\(|\\)\\)' : '|\\(\\([\\s\\S]*?\\)\\)') : '';
		return new RegExp('<!--[\\s\\S]*?-->|<script\\b[^>]*>[\\s\\S]*?<\\/script\\s*>|<style\\b[^>]*>[\\s\\S]*?<\\/style\\s*>|<pre\\b[^>]*>[\\s\\S]*?<\\/pre\\s*>|<code\\b[^>]*>[\\s\\S]*?<\\/code\\s*>|<textarea\\b[^>]*>[\\s\\S]*?<\\/textarea\\s*>|<template\\b[^>]*>[\\s\\S]*?<\\/template\\s*>|<svg\\b[^>]*>[\\s\\S]*?<\\/svg\\s*>|<math\\b[^>]*>[\\s\\S]*?<\\/math\\s*>|<noscript\\b[^>]*>[\\s\\S]*?<\\/noscript\\s*>|<iframe\\b[^>]*>[\\s\\S]*?<\\/iframe\\s*>|<object\\b[^>]*>[\\s\\S]*?<\\/object\\s*>|<\\/?[A-Za-z][^>]*>|' + shortcodePattern(profile) + footnote + '|https?:\\/\\/[^\\s<>"\']+|&(?:#\\d+|#x[0-9a-f]+|[a-z][a-z0-9]+);', 'gi');
	}

	function inlineCodeTranslation(token, profile) {
		if (!profile.translateInlineGlossary || profile.sourcePrimaryLanguage !== 'bn' || profile.targetPrimaryLanguage !== 'en') {
			return token;
		}
		var parts = String(token || '').match(/^(<code\b[^>]*>)([ \t]*)([\u0980-\u09FF]+(?:[ \t]+[\u0980-\u09FF]+)*)([ \t]*)(<\/code\s*>)$/i);
		if (!parts) { return token; }
		var entry = profile.glossary.find(function (item) {
			return item.source === parts[3] && /^[A-Za-z][A-Za-z0-9 ,.:;!?()'"-]*$/.test(item.target);
		});
		return entry ? parts[1] + parts[2] + entry.target + parts[4] + parts[5] : token;
	}

	function fixedMarkupPlan(value, profile) {
		var pattern = markupPattern(profile, true);
		var plan = [];
		var lastIndex = 0;
		var match;
		while ((match = pattern.exec(value)) !== null) {
			if (match.index > lastIndex) {
				plan.push({ value: value.slice(lastIndex, match.index), translate: true });
			}
			plan.push({ value: inlineCodeTranslation(match[0], profile), translate: false, protected: true });
			lastIndex = pattern.lastIndex;
		}
		if (lastIndex < value.length) {
			plan.push({ value: value.slice(lastIndex), translate: true });
		}
		return plan;
	}

	function isBengaliChar(value) {
		return !!value && /[\u0980-\u09FF]/u.test(value);
	}

	function isWholeBengaliTerm(value, index, term) {
		var first = term.charAt(0);
		var last = term.charAt(term.length - 1);
		var before = index > 0 ? value.charAt(index - 1) : '';
		var after = index + term.length < value.length ? value.charAt(index + term.length) : '';

		// Do not replace the root of an inflected Bengali word. A bare
		// “মুহাম্মদ” must not split “মুহাম্মদের” into “Muhammadদের”.
		return !(isBengaliChar(first) && isBengaliChar(before)) && !(isBengaliChar(last) && isBengaliChar(after));
	}

	function terminologyPlan(value, profile) {
		var glossary = {};
		profile.glossary.forEach(function (entry) {
			if (entry && entry.source && entry.target) {
				glossary[String(entry.source)] = String(entry.target);
			}
		});
		// Only a recognised complete label may use visarga as a colon. Never
		// normalise the Bengali letter inside words such as দুঃখ.
		if (profile.sourcePrimaryLanguage === 'bn' && profile.targetPrimaryLanguage === 'en') {
			Object.keys(glossary).forEach(function (term) {
				if (/^[\u0980-\u09FF ]+$/.test(term) && /(?:ভূমিকা|উপসংহার|সারসংক্ষেপ|অনুবাদ|অর্থ|আরবি|পরিচ্ছেদ|বর্ণনাকারী)$/.test(term)) {
					['ঃ', ':', ' ঃ', ' :'].forEach(function (colon) {
						if (!Object.prototype.hasOwnProperty.call(glossary, term + colon)) {
							glossary[term + colon] = glossary[term].replace(/:$/, '') + ':';
						}
					});
				}
			});
		}

		var protectedTerms = {};
		profile.protectedTerms.forEach(function (term) {
			if (term) {
				protectedTerms[String(term)] = true;
			}
		});

		var literals = Object.keys(glossary).concat(Object.keys(protectedTerms)).filter(function (literal, index, all) {
			return all.indexOf(literal) === index;
		}).sort(function (a, b) {
			return b.length - a.length;
		});
		if (!literals.length && !profile.preserveArabic) {
			return [{ value: value, translate: true }];
		}
		var plan = [];
		var textStart = 0;
		var index = 0;
		while (index < value.length) {
			var protectedValue = '';
			var protectedTarget = '';

			if (profile.preserveArabic && /[\u0600-\u06FF\u0750-\u077F\u08A0-\u08FF\uFB50-\uFDFF\uFE70-\uFEFF]/u.test(value.charAt(index))) {
				var arabicMatch = value.slice(index).match(/^[\u0600-\u06FF\u0750-\u077F\u08A0-\u08FF\uFB50-\uFDFF\uFE70-\uFEFF]+(?:[\s\u200C\u200D.,،؛؟:"'“”‘’()\[\]{}\-–—]+[\u0600-\u06FF\u0750-\u077F\u08A0-\u08FF\uFB50-\uFDFF\uFE70-\uFEFF]+)*/u);
				if (arabicMatch) {
					protectedValue = arabicMatch[0];
					protectedTarget = protectedValue;
				}
			}

			if (!protectedValue) {
				for (var literalIndex = 0; literalIndex < literals.length; literalIndex += 1) {
					var literal = literals[literalIndex];
					if (value.slice(index, index + literal.length) === literal && isWholeBengaliTerm(value, index, literal)) {
						protectedValue = literal;
						protectedTarget = Object.prototype.hasOwnProperty.call(glossary, literal) ? glossary[literal] : literal;
						break;
					}
				}
			}

			if (!protectedValue) {
				index += 1;
				continue;
			}

			if (index > textStart) {
				plan.push({ value: value.slice(textStart, index), translate: true });
			}
			plan.push({ value: protectedTarget, translate: false, protected: true });
			index += protectedValue.length;
			textStart = index;
		}

		if (textStart < value.length) {
			plan.push({ value: value.slice(textStart), translate: true });
		}
		return plan;
	}

	function fieldPlan(value, preserveMarkup, profile) {
		var markup = preserveMarkup ? fixedMarkupPlan(value || '', profile) : [{ value: value || '', translate: true }];
		var plan = [];
		markup.forEach(function (token) {
			if (!token.translate) {
				plan.push(token);
				return;
			}
			splitText(token.value, profile.chunkSize).forEach(function (piece) {
				plan.push({ value: piece, translate: hasLetters(piece), terminology: terminologyPlan(piece, profile) });
			});
		});
		return plan;
	}

	function needsEnglishBoundary(left, right, profile) {
		if (profile.targetPrimaryLanguage !== 'en' || !left || !right) {
			return false;
		}
		var leftChar = left.charAt(left.length - 1);
		var rightChar = right.charAt(0);
		return /[A-Za-z0-9]/.test(leftChar) && /[A-Za-z0-9]/.test(rightChar);
	}

	function joinPieces(pieces, profile) {
		var output = '';
		pieces.forEach(function (piece) {
			if (needsEnglishBoundary(output, piece, profile)) {
				output += ' ';
			}
			output += piece;
		});
		return output;
	}

	async function translatePiece(translator, value, profile) {
		var leading = (value.match(/^\s*/) || [''])[0];
		var trailing = (value.match(/\s*$/) || [''])[0];
		var core = value.slice(leading.length, value.length - trailing.length);
		if (!core) {
			return value;
		}

		var translated;
		try {
			translated = await translator.translate(core);
		} catch (firstError) {
			if (state.cancelled || profile.provider === 'cloudflare') { throw firstError; }
			if (core.length < 500) {
				throw firstError;
			}
			var smaller = splitText(core, Math.max(400, Math.floor(profile.chunkSize / 2)));
			var recovered = [];
			for (var index = 0; index < smaller.length; index += 1) {
				recovered.push(await translator.translate(smaller[index]));
			}
			translated = recovered.join('');
		}

		if (typeof translated !== 'string' || !translated.trim()) {
			throw new Error(config.strings.emptyTranslation || 'The browser returned an empty translation. The source was not changed.');
		}
		// One bounded retry also covers short untranslated phrases. Retain the
		// first result if the retry fails or leaves more Bengali behind.
		if (profile.provider !== 'cloudflare' && profile.targetPrimaryLanguage === 'en' && hasBengali(core) && hasBengali(translated) && !state.cancelled) {
			var retryPieces = splitText(core, Math.max(300, Math.floor(profile.chunkSize / 2)));
			try {
				var retryOutput = [];
				for (var retryIndex = 0; retryIndex < retryPieces.length; retryIndex += 1) {
					if (state.cancelled) { throw new Error(config.strings.cancelled); }
					var retried = await translator.translate(retryPieces[retryIndex]);
					if (typeof retried !== 'string' || !retried.trim()) { throw new Error('Empty retry'); }
					retryOutput.push(retried);
				}
				var candidate = retryOutput.join('');
				if ((candidate.match(/[\u0980-\u09FF]/g) || []).length < (translated.match(/[\u0980-\u09FF]/g) || []).length) {
					translated = candidate;
				}
			} catch (retryError) { /* Keep the available result for review. */ }
		}

		// Only the browser result is normalised. Applying English cleanup after
		// the immutable syntax and translated text have been recombined corrupts
		// Gutenberg JSON such as `sizeSlug` and `linkDestination`.
		if (profile.targetPrimaryLanguage === 'en') {
			translated = String(translated).replace(/\s+([,.;!?])/g, '$1');
		}

		return leading + translated + trailing;
	}

	async function translateText(translator, piece, profile) {
		var parts = piece.terminology || terminologyPlan(piece.value, profile);
		var unresolved = parts.some(function (part) {
			return part.translate && (profile.sourcePrimaryLanguage === 'bn' && profile.targetPrimaryLanguage === 'en' ? hasBengali(part.value) : hasLetters(part.value));
		});
		if (!unresolved) { return joinPieces(parts.map(function (part) { return part.value; }), profile); }
		if (!parts.some(function (part) { return part.protected; })) {
			return translatePiece(translator, piece.value, profile);
		}

		// Retain sentence context around terminology. Protected Arabic is replaced
		// with an opaque marker; Latin glossary hints help the local model interpret
		// the sentence. If any marker is damaged, use the conservative fragment path.
		var prefix = 'SSPLLKEEP';
		while (piece.value.indexOf(prefix) !== -1 || parts.some(function (part) { return part.value.indexOf(prefix) !== -1; })) { prefix += 'Z'; }
		var replacements = [];
		var contextual = parts.map(function (part) {
			if (!part.protected) { return part.value; }
			var index = replacements.length;
			var start = prefix + index + 'BEGIN';
			var end = prefix + index + 'END';
			replacements.push({ start: start, end: end, value: part.value });
			return start + ' ' + (/^[A-Za-z0-9 ,.:;!?()'"-]+$/.test(part.value) ? part.value : 'quotation') + ' ' + end;
		}).join('');
		var result = '';
		if (profile.provider !== 'cloudflare' && contextual.length <= profile.chunkSize * 2) {
			try { result = await translatePiece(translator, contextual, profile); }
			catch (contextError) { /* Retry with smaller protected fragments below. */ }
		}
		var valid = replacements.every(function (item) {
			return result.split(item.start).length === 2 && result.split(item.end).length === 2 && result.indexOf(item.start) < result.indexOf(item.end);
		});
		if (valid) {
			var spans = replacements.map(function (item) {
				return { start: result.indexOf(item.start), end: result.indexOf(item.end) + item.end.length, value: item.value };
			}).sort(function (a, b) { return a.start - b.start; });
			valid = spans.every(function (span, index) { return !index || spans[index - 1].end <= span.start; });
			if (valid) {
				for (var index = spans.length - 1; index >= 0; index -= 1) {
					result = result.slice(0, spans[index].start) + spans[index].value + result.slice(spans[index].end);
				}
				if (result.indexOf(prefix) === -1) { return result; }
			}
		}
		state.contextFallbacks = (state.contextFallbacks || 0) + 1;
		var output = [];
		for (var partIndex = 0; partIndex < parts.length; partIndex += 1) {
			if (state.cancelled) { throw new Error(config.strings.cancelled); }
			var part = parts[partIndex];
			output.push(part.translate && hasLetters(part.value) ? await translatePiece(translator, part.value, profile) : part.value);
		}
		return joinPieces(output, profile);
	}

	async function executePlans(translator, plans, profile, key) {
		state.contextFallbacks = 0;
		var total = plans.reduce(function (count, plan) {
			return count + plan.filter(function (piece) { return piece.translate; }).length;
		}, 0);
		if (key === undefined || !state.checkpoint || state.checkpoint.key !== key) { state.checkpoint = {key:key,outputs:[[],[],[]],completed:0}; }
		var checkpoint = state.checkpoint;
		checkpoint.total = total;
		var completed = checkpoint.completed;
		var outputs = [];
		setProgress(total ? Math.round(completed / total * 100) : 0, true);

		for (var fieldIndex = 0; fieldIndex < plans.length; fieldIndex += 1) {
			var fieldOutput = checkpoint.outputs[fieldIndex];
			for (var pieceIndex = fieldOutput.length; pieceIndex < plans[fieldIndex].length; pieceIndex += 1) {
				if (state.cancelled) {
					throw new Error(config.strings.cancelled);
				}
				var piece = plans[fieldIndex][pieceIndex];
				if (piece.translate) {
					fieldOutput.push(await translateText(translator, piece, profile));
					completed += 1;
					checkpoint.completed = completed;
					setProgress(total ? Math.round(completed / total * 100) : 100, true);
				} else {
					fieldOutput.push(piece.value);
				}
			}
			outputs.push(joinPieces(fieldOutput, profile));
		}
		return outputs;
	}

	function collectMatches(value, pattern) {
		var matches = [];
		var match;
		pattern.lastIndex = 0;
		while ((match = pattern.exec(value)) !== null) {
			matches.push(match[0]);
		}
		return matches;
	}

	function immutableTokens(value, profile) {
		return collectMatches(value || '', markupPattern(profile || {}, false));
	}

	function citationEnvelopeCount(value) {
		return collectMatches(value || '', /\(\([\s\S]*?\)\)/g).length;
	}

	function structureDifference(sourceTokens, translatedTokens, profile) {
		var limit = Math.max(sourceTokens.length, translatedTokens.length);
		for (var index = 0; index < limit; index += 1) {
			if (sourceTokens[index] !== translatedTokens[index] && (!profile || inlineCodeTranslation(sourceTokens[index], profile) !== translatedTokens[index])) {
				var expected = sourceTokens[index] || '(missing)';
				var received = translatedTokens[index] || '(missing)';
				return 'Item ' + (index + 1) + ': expected ' + expected.slice(0, 100) + '; received ' + received.slice(0, 100);
			}
		}
		return '';
	}

	function arabicRuns(value) {
		return collectMatches(value || '', /[\u0600-\u06FF\u0750-\u077F\u08A0-\u08FF\uFB50-\uFDFF\uFE70-\uFEFF]+(?:[\s\u200C\u200D.,،؛؟:"'“”‘’()\[\]{}\-–—]+[\u0600-\u06FF\u0750-\u077F\u08A0-\u08FF\uFB50-\uFDFF\uFE70-\uFEFF]+)*/gu);
	}

	function visibleText(value, profile) {
		return String(value || '')
			.replace(/<!--[\s\S]*?-->/g, ' ')
			.replace(/<script\b[^>]*>[\s\S]*?<\/script\s*>/gi, ' ')
			.replace(/<style\b[^>]*>[\s\S]*?<\/style\s*>/gi, ' ')
			.replace(/<[^>]+>/g, ' ')
			.replace(/https?:\/\/[^\s<>'"]+/gi, ' ')
			.replace(new RegExp(shortcodePattern(profile || {}), 'gi'), ' ');
	}

	function malformedEnglish(value, profile) {
		var text = visibleText(value, profile);
		// Only inspect plausible protected-term + English-word joins. A prefix
		// such as “a”, “is” or “the” matches thousands of normal words and is
		// therefore not evidence of a missing space.
		var joinedPattern = /\b(?:qur[’']an|muhammad|aisha|allah|hadith|sahih|islam|mahr|mahram|introduction|conclusion|section|narrator|summary|abu|ibn|sunan|jami|dar|ghazwa|hindustan|rasulullah)(?:the|an|and|or|of|to|in|for|from|is|are|was|were|has|have|had|with|by|on|as|it|he|she|which|whose|must|can|will|not|only|also|then|before|after|one|two)\b/gi;
		var joined = text.match(joinedPattern) || [];
		var bengali = (text.match(/[\u0980-\u09FF]/g) || []).length;
		var bengaliExamples = text.split(/[\n.!?।]+/).filter(function (part) {
			return /[\u0980-\u09FF]/.test(part);
		}).map(function (part) {
			var compact = part.replace(/\s+/g, ' ').trim();
			return compact.length > 90 ? compact.slice(0, 90) + '...' : compact;
		}).filter(function (part, index, all) {
			return part && all.indexOf(part) === index;
		}).slice(0, 5);
		return { joined: Array.from(new Set(joined)).slice(0, 20), bengali: bengali, bengaliExamples: bengaliExamples };
	}

	function sameArray(first, second) {
		return JSON.stringify(first) === JSON.stringify(second);
	}

	function selected(field) {
		if (!scopes.length) {
			return true;
		}
		return scopes.some(function (scope) {
			return scope.value === field && scope.checked;
		});
	}

	function qualityReport() {
		var profile = profileFor(state.payload);
		var source = state.payload || { title: '', excerpt: '', content: '' };
		var translated = { title: title.value, excerpt: excerpt.value, content: content.value };
		var critical = [];
		var warnings = [];

		['excerpt', 'content'].forEach(function (field) {
			var sourceTokens = immutableTokens(source[field], profile);
			var translatedTokens = immutableTokens(translated[field], profile);
			var detail = structureDifference(sourceTokens, translatedTokens, profile);
			if (detail) {
				critical.push(config.strings.structureChanged + (detail ? ' ' + detail : ''));
			}
			if (citationEnvelopeCount(source[field]) !== citationEnvelopeCount(translated[field])) {
				critical.push(config.strings.footnotesChanged);
			}
		});

		if (profile.preserveArabic) {
			var sourceArabic = arabicRuns(source.title + '\n' + source.excerpt + '\n' + source.content);
			var translatedArabic = arabicRuns(translated.title + '\n' + translated.excerpt + '\n' + translated.content);
			if (!sameArray(sourceArabic, translatedArabic)) {
				critical.push(config.strings.arabicChanged);
			}
		}

		var output = translated.title + '\n' + translated.excerpt + '\n' + translated.content;
		var codePattern = /<(pre|code)\b[^>]*>[\s\S]*?<\/\1\s*>/gi;
		var protectedCode = collectMatches(output, codePattern).join('\n');
		var ordinaryOutput = output.replace(codePattern, ' ');
		var languageQuality = malformedEnglish(ordinaryOutput, profile);
		if (profile.warnBengaliResidue && profile.targetPrimaryLanguage === 'en') {
			var protectedBengali = (visibleText(protectedCode, profile).match(/[\u0980-\u09FF]/g) || []).length;
			if (protectedBengali) {
				warnings.push((config.strings.protectedBengali || 'Bengali remains in protected code (kept intentionally; review the inline glossary setting):') + ' ' + protectedBengali);
			}
			if (languageQuality.bengali) {
				var residueMessage = config.strings.bengaliResidue + ' ' + languageQuality.bengali;
				if (languageQuality.bengaliExamples.length && config.strings.bengaliResidueExamples) {
					residueMessage += ' ' + config.strings.bengaliResidueExamples + ' ' + languageQuality.bengaliExamples.join(' | ');
				}
				warnings.push(residueMessage);
			}
		}
		var prose = visibleText(ordinaryOutput, profile);
		if (profile.targetPrimaryLanguage === 'en' && /Bengali (?:translation|meaning)\s*[:ঃ]/i.test(prose)) {
			warnings.push(config.strings.oldLabel);
		}
		var repeated = collectMatches(prose, /\b([A-Za-z]{2,})[ \t]+\1\b/gi).filter(function (part, index, all) { return all.indexOf(part) === index; }).slice(0, 5);
		if (profile.targetPrimaryLanguage === 'en' && profile.warnMalformedEnglish && repeated.length) {
			warnings.push(config.strings.repeatedWords + ' ' + repeated.join(' | '));
		}
		if (state.contextFallbacks) {
			warnings.push((config.strings.contextFallback || 'Some passages used protected-fragment translation. Review their sentence flow:') + ' ' + state.contextFallbacks);
		}
		if (profile.warnMalformedEnglish && languageQuality.joined.length) {
			warnings.push(config.strings.joinedWords + ' ' + languageQuality.joined.join(', '));
		}

		return {
			critical: Array.from(new Set(critical)),
			warnings: Array.from(new Set(warnings)),
			blocked: profile.blockCriticalErrors && critical.length > 0
		};
	}

	function renderQuality() {
		if (!quality || !state.payload || preview.hidden) {
			state.qualityBlocked = false;
			return { critical: [], warnings: [], blocked: false };
		}
		var report = qualityReport();
		state.qualityBlocked = report.blocked;
		quality.className = 'ss-pll-translator__quality';
		if (report.critical.length) {
			quality.classList.add('has-errors');
		} else if (report.warnings.length) {
			quality.classList.add('has-warnings');
		} else {
			quality.classList.add('is-clean');
		}
		var messages = report.critical.concat(report.warnings);
		quality.textContent = messages.length ? messages.join('\n') : config.strings.qualityPassed;
		createButton.disabled = state.busy || report.blocked;
		return report;
	}

	checkButton.addEventListener('click', async function () {
		setBusy(true, false);
		try {
			var payload = await loadSource();
			await checkAvailability(payload);
		} catch (error) {
			setStatus(errorMessage(error), 'error');
		} finally {
			setBusy(false, false);
		}
	});

	async function runTranslation(resuming) {
		if (!resuming) state.checkpoint = null;
		state.cancelled = false;
		state.qualityBlocked = false;
		cancelButton.disabled = false;
		var hadPreview = !preview.hidden;
		var previous = { title: title.value, excerpt: excerpt.value, content: content.value };
		var previousPayload = state.payload;
		preview.hidden = true;
		setBusy(true, true);
		try {
			var payload = await loadSource();
			var profile = profileFor(payload);
			var translator = await getTranslator(payload);
			setStatus(config.strings.translating, 'working');
			var plans = [
				selected('title') ? fieldPlan(payload.title, false, profile) : [{ value: hadPreview ? previous.title : payload.title, translate: false }],
				selected('excerpt') ? fieldPlan(payload.excerpt, true, profile) : [{ value: hadPreview ? previous.excerpt : payload.excerpt, translate: false }],
				selected('content') ? fieldPlan(payload.content, true, profile) : [{ value: hadPreview ? previous.content : payload.content, translate: false }]
			];
			var key = JSON.stringify([payload.sourceSignature,payload.targetSlug,payload.provider || 'browser',payload.cloud && payload.cloud.revision,profile,scopes.map(function (scope) { return scope.checked; }),['title','excerpt','content'].map(function (field) { return selected(field) ? '' : previous[field]; })]);
			var output = await executePlans(translator, plans, profile, key);
			if (state.cancelled) {
				throw new Error(config.strings.cancelled);
			}
			title.value = output[0];
			excerpt.value = output[1];
			content.value = output[2];
			preview.hidden = false;
			state.checkpoint = null;
			setStatus(config.strings.previewReady, 'success');
			renderQuality();
		} catch (error) {
			if (hadPreview) { state.payload = previousPayload; preview.hidden = false; }
			setStatus(errorMessage(error), state.cancelled ? 'notice' : 'error');
		} finally {
			setProgress(state.checkpoint && state.checkpoint.total ? Math.round(state.checkpoint.completed / state.checkpoint.total * 100) : 0, !!state.checkpoint);
			setBusy(false, false);
			renderQuality();
		}
	}
	translateButton.addEventListener('click', function () { return runTranslation(false); });
	if (resumeButton) resumeButton.addEventListener('click', function () { return runTranslation(true); });

	cancelButton.addEventListener('click', function () {
		state.cancelled = true;
		if (state.controller) state.controller.abort();
		cancelButton.disabled = true;
		setStatus(config.strings.cancelled, 'notice');
	});

	createButton.addEventListener('click', async function () {
		if (!title.value.trim()) {
			setStatus(config.strings.emptyTitle, 'error');
			title.focus();
			return;
		}

		var report = renderQuality();
		if (report.blocked) {
			setStatus(config.strings.qualityBlocked, 'error');
			return;
		}

		var created = false;
		setBusy(true, false);
		setStatus(config.strings.creating, 'working');
		try {
			var result = await request('shongshoy_polylang_browser_translation_create_draft', {
				target_lang: target.value,
				source_signature: state.payload ? state.payload.sourceSignature : '',
				title: title.value,
				excerpt: excerpt.value,
				content: content.value
			});
			status.textContent = '';
			status.className = 'ss-pll-translator__status is-success';
			status.appendChild(document.createTextNode(config.strings.created + ' '));
			if (result.editUrl) {
				var link = document.createElement('a');
				link.href = result.editUrl;
				link.textContent = config.strings.editDraft;
				status.appendChild(link);
			}
			if (result.warnings && result.warnings.length) {
				status.appendChild(document.createTextNode(' ' + result.warnings.join(' ')));
			}
			created = true;
		} catch (error) {
			setStatus(errorMessage(error), 'error');
		} finally {
			setBusy(false, false);
			if (created) {
				createButton.disabled = true;
				translateButton.disabled = true;
				target.disabled = true;
			}
		}
	});

	[title, excerpt, content].forEach(function (field) {
		field.addEventListener('input', renderQuality);
	});

	function resetSelection() {
		state.payload = null;
		state.checkpoint = null;
		state.cancelled = false;
		state.qualityBlocked = false;
		preview.hidden = true;
		cancelButton.disabled = false;
		destroyTranslator();
		setProgress(0, false);
		setStatus('', '');
		if (quality) {
			quality.textContent = '';
			quality.className = 'ss-pll-translator__quality';
		}
		if (resumeButton) resumeButton.hidden = true;
	}
	target.addEventListener('change', resetSelection);
	if (provider) provider.addEventListener('change', resetSelection);
}());
