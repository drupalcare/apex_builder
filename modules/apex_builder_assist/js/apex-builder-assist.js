/**
 * @file
 * AI Studio client behavior: fill fields and render the draft preview.
 *
 * Writes into a live CKEditor 5 instance when one is attached to a field, and
 * otherwise into the plain input — so rich-text and simple fields both update
 * without replacing any DOM.
 *
 * @param {object} Drupal
 *   The Drupal global object.
 */

((Drupal) => {
  /**
   * Finds the CKEditor 5 editor bound to a given source element.
   *
   * @param {HTMLElement} element
   *   The textarea a rich-text field renders into.
   *
   * @return {?object}
   *   The editor instance, or null when the field has no CKEditor.
   */
  const findEditor = (element) => {
    if (!Drupal.CKEditor5Instances) {
      return null;
    }
    // airbnb's no-restricted-syntax bans for...of on a regenerator-runtime
    // argument that does not apply here: APEX targets evergreen browsers
    // (docs/APEX-BROWSER-POLICY.md), where for...of is native. The
    // alternative -- spreading a Map iterator into an array just to call
    // .find() -- allocates for no benefit.
    // eslint-disable-next-line no-restricted-syntax
    for (const editor of Drupal.CKEditor5Instances.values()) {
      if (editor.sourceElement === element) {
        return editor;
      }
    }
    return null;
  };

  /**
   * Writes a value into a field's editor or input.
   *
   * @param {string} field
   *   The field machine name.
   * @param {string} value
   *   The text to place in the field.
   */
  const fillField = (field, value) => {
    const input = document.querySelector(`[name="${field}[0][value]"]`);
    if (!input) {
      return;
    }
    const editor = findEditor(input);
    if (editor) {
      editor.setData(value);
      return;
    }
    input.value = value;
    input.dispatchEvent(new Event('input', { bubbles: true }));
  };

  /**
   * Splits an autocomplete-tags value into its tags.
   *
   * Follows core's Tags::explode(): a tag holding a comma or a quote is wrapped
   * in quotes, with inner quotes doubled.
   *
   * @param {string} value
   *   The input's value.
   *
   * @return {Array<string>}
   *   The tags, without their quoting.
   */
  const splitTags = (value) =>
    Array.from(
      value.matchAll(/(?:^|,\s*)("[^"]*(?:""[^"]*)*"|[^",]*)/g),
      (match) =>
        match[1]
          .replace(/^"(.*)"$/, '$1')
          .replace(/""/g, '"')
          .trim(),
    ).filter(Boolean);

  /**
   * Quotes one tag the way core's Tags::encode() does.
   *
   * @param {string} tag
   *   The tag.
   *
   * @return {string}
   *   The tag, quoted when it holds a comma or a quote.
   */
  const encodeTag = (tag) =>
    /[",]/.test(tag) ? `"${tag.replace(/"/g, '""')}"` : tag;

  /**
   * Adds suggested terms to a tags input, after the tags already in it.
   *
   * @param {HTMLInputElement} input
   *   The autocomplete-tags input.
   * @param {Array<{id: number, name: string}>} terms
   *   The suggested terms.
   */
  const addTags = (input, terms) => {
    const chosen = splitTags(input.value);
    // The editor may have typed a name without picking the suggestion, so a
    // term counts as chosen by its id or by its bare name.
    const isChosen = (term) =>
      chosen.some(
        (tag) =>
          tag.endsWith(` (${term.id})`) ||
          tag.toLowerCase() === term.name.toLowerCase(),
      );
    const added = terms
      .filter((term) => !isChosen(term))
      .map((term) => `${term.name} (${term.id})`);
    if (added.length === 0) {
      return;
    }
    // What the editor typed is kept as it is; only the separator is ours.
    const typed = input.value.replace(/[\s,]+$/, '');
    input.value = [typed, ...added.map(encodeTag)].filter(Boolean).join(', ');
    input.dispatchEvent(new Event('change', { bubbles: true }));
  };

  /**
   * Selects suggested terms, keeping every option already selected.
   *
   * @param {HTMLSelectElement} select
   *   The select element.
   * @param {Array<{id: number, name: string}>} terms
   *   The suggested terms.
   */
  const addOptions = (select, terms) => {
    const isNone = (value) => value === '' || value === '_none';
    // A single select holds one term: never swap the editor's for ours.
    if (!select.multiple && !isNone(select.value)) {
      return;
    }
    const ids = terms.map((term) => String(term.id));
    const options = Array.from(select.options);
    const matches = options.filter((option) => ids.includes(option.value));
    if (matches.length === 0) {
      return;
    }
    if (select.multiple) {
      options
        .filter((option) => isNone(option.value))
        .forEach((option) => {
          option.selected = false;
        });
      matches.forEach((option) => {
        option.selected = true;
      });
    } else {
      matches[0].selected = true;
    }
    select.dispatchEvent(new Event('change', { bubbles: true }));
  };

  /**
   * Adds suggested terms to a taxonomy field's widget.
   *
   * Terms the editor already chose always stay. Detects the widget from the
   * DOM: an autocomplete-tags text input takes "Name (id)" references; a select
   * takes the matching option values.
   *
   * @param {string} field
   *   The field machine name.
   * @param {Array<{id: number, name: string}>} terms
   *   The suggested terms.
   */
  const fillTaxonomy = (field, terms) => {
    const tags = document.querySelector(`input[name="${field}[target_id]"]`);
    if (tags) {
      addTags(tags, terms);
      return;
    }
    const select = document.querySelector(
      `select[name="${field}[]"], select[name="${field}"]`,
    );
    if (select) {
      addOptions(select, terms);
      return;
    }
    terms.forEach((t) => {
      const checkbox = document.querySelector(
        `input[name="${field}[${t.id}]"]`,
      );
      if (checkbox) {
        checkbox.checked = true;
        checkbox.dispatchEvent(new Event('change', { bubbles: true }));
      }
    });
  };

  /**
   * Builds a button element.
   *
   * @param {string} label
   *   The button text.
   * @param {string} variant
   *   A modifier suffix for the BEM class.
   * @param {Function} onClick
   *   The click handler.
   *
   * @return {HTMLButtonElement}
   *   The button.
   */
  const button = (label, variant, onClick) => {
    const el = document.createElement('button');
    el.type = 'button';
    // Use Drupal's own button classes so the admin theme colors them (in light
    // and dark); this file only lays them out. Accept is the primary action.
    const primary = variant === 'accept' ? ' button--primary' : '';
    el.className = `button${primary} apex-builder-studio__action apex-builder-studio__action--${variant}`;
    el.textContent = label;
    el.addEventListener('click', onClick);
    return el;
  };

  /**
   * Renders the draft preview with Accept and Regenerate controls.
   *
   * @param {object} fields
   *   Machine name => { label, text } for each drafted field.
   * @param {object} taxonomy
   *   Machine name => { label, terms: [{id, name}] } for suggested terms.
   * @param {?HTMLElement} host
   *   The element to render into.
   * @param {?HTMLElement} trigger
   *   The button that asked for the draft: Regenerate presses it again, and it
   *   takes the focus after Accept.
   */
  const renderPreview = (fields, taxonomy, host, trigger) => {
    if (!host) {
      return;
    }
    const terms = taxonomy || {};
    host.textContent = '';

    const head = document.createElement('div');
    head.className = 'apex-builder-studio__preview-head';
    head.textContent = Drupal.t('Draft ready — review before applying');
    host.appendChild(head);

    Object.keys(fields).forEach((name) => {
      const item = document.createElement('div');
      item.className = 'apex-builder-studio__preview-item';
      const label = document.createElement('div');
      label.className = 'apex-builder-studio__preview-label';
      label.textContent = fields[name].label;
      const text = document.createElement('div');
      text.className = 'apex-builder-studio__preview-text';
      text.textContent = fields[name].text;
      item.append(label, text);
      host.appendChild(item);
    });

    Object.keys(terms).forEach((name) => {
      const item = document.createElement('div');
      item.className = 'apex-builder-studio__preview-item';
      const label = document.createElement('div');
      label.className = 'apex-builder-studio__preview-label';
      label.textContent = terms[name].label;
      const chips = document.createElement('div');
      chips.className = 'apex-builder-studio__preview-terms';
      chips.textContent = terms[name].terms.map((t) => t.name).join(', ');
      item.append(label, chips);
      host.appendChild(item);
    });

    const foot = document.createElement('div');
    foot.className = 'apex-builder-studio__preview-foot';
    foot.appendChild(
      button(Drupal.t('Accept & fill'), 'accept', () => {
        Object.keys(fields).forEach((name) =>
          fillField(name, fields[name].text),
        );
        Object.keys(terms).forEach((name) =>
          fillTaxonomy(name, terms[name].terms),
        );
        host.textContent = '';
        // Announce the result and return focus to a stable control, since the
        // preview (which held focus) is now gone (WCAG 2.1 AA 4.1.3 and 2.4.3).
        if (Drupal.announce) {
          Drupal.announce(Drupal.t('Draft applied to the form.'));
        }
        if (trigger) {
          trigger.focus();
        }
      }),
    );
    foot.appendChild(
      button(Drupal.t('Regenerate'), 'regenerate', () => {
        if (trigger) {
          trigger.dispatchEvent(new MouseEvent('mousedown'));
          trigger.click();
        }
      }),
    );
    host.appendChild(foot);
  };

  /**
   * Ajax command: offer new text for one field (per-field Improve).
   *
   * The text is shown for review under the Improve button; the field changes
   * only when the editor accepts it.
   *
   * @param {Drupal.Ajax} ajax
   *   The ajax object; its element is the Improve button.
   * @param {object} response
   *   The command payload with `field` and `value`.
   */
  Drupal.AjaxCommands.prototype.apexBuilderAssistFill = (ajax, response) => {
    const trigger = ajax.element;
    let host = trigger.nextElementSibling;
    if (!host || !host.classList.contains('apex-builder-assist__preview')) {
      host = document.createElement('div');
      host.className = 'apex-builder-assist__preview';
      trigger.after(host);
    }
    const input = document.querySelector(
      `[name="${response.field}[0][value]"]`,
    );
    const label =
      input && input.labels && input.labels.length > 0
        ? input.labels[0].textContent.trim()
        : response.field;
    renderPreview(
      { [response.field]: { label, text: response.value } },
      {},
      host,
      trigger,
    );
    // The preview appears without moving focus; announce it so assistive
    // technology users know the Improve completed (WCAG 4.1.3).
    if (Drupal.announce) {
      Drupal.announce(
        Drupal.t(
          'Suggestion ready. Review it below the button before applying.',
        ),
      );
    }
  };

  /**
   * Ajax command: show the drafted fields in the review preview.
   *
   * @param {Drupal.Ajax} ajax
   *   The ajax object.
   * @param {object} response
   *   The command payload with `fields`.
   */
  Drupal.AjaxCommands.prototype.apexBuilderAssistPreview = (ajax, response) => {
    renderPreview(
      response.fields,
      response.taxonomy,
      document.querySelector('.apex-builder-studio__preview'),
      document.querySelector('.apex-builder-studio__generate'),
    );
  };
})(Drupal);
