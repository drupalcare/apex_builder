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
   * Fills a taxonomy field's widget with suggested terms.
   *
   * Detects the widget from the DOM: an autocomplete-tags text input takes
   * "Name (id)" references; a select takes the matching option values.
   *
   * @param {string} field
   *   The field machine name.
   * @param {Array<{id: number, name: string}>} terms
   *   The suggested terms.
   */
  const fillTaxonomy = (field, terms) => {
    const tags = document.querySelector(`input[name="${field}[target_id]"]`);
    if (tags) {
      tags.value = terms.map((t) => `${t.name} (${t.id})`).join(', ');
      tags.dispatchEvent(new Event('change', { bubbles: true }));
      return;
    }
    const select = document.querySelector(
      `select[name="${field}[]"], select[name="${field}"]`,
    );
    if (select) {
      const ids = terms.map((t) => String(t.id));
      Array.from(select.options).forEach((option) => {
        option.selected = ids.includes(option.value);
      });
      select.dispatchEvent(new Event('change', { bubbles: true }));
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
   */
  const renderPreview = (fields, taxonomy) => {
    const host = document.querySelector('.apex-builder-studio__preview');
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
        const generate = document.querySelector(
          '.apex-builder-studio__generate',
        );
        if (generate) {
          generate.focus();
        }
      }),
    );
    foot.appendChild(
      button(Drupal.t('Regenerate'), 'regenerate', () => {
        const generate = document.querySelector(
          '.apex-builder-studio__generate',
        );
        if (generate) {
          generate.dispatchEvent(new MouseEvent('mousedown'));
          generate.click();
        }
      }),
    );
    host.appendChild(foot);
  };

  /**
   * Ajax command: fill one field directly (per-field Improve).
   *
   * @param {Drupal.Ajax} ajax
   *   The ajax object.
   * @param {object} response
   *   The command payload with `field` and `value`.
   */
  Drupal.AjaxCommands.prototype.apexBuilderAssistFill = (ajax, response) => {
    fillField(response.field, response.value);
    // The field content changes in place, without moving focus; announce it so
    // assistive-technology users know the Improve completed (WCAG 4.1.3).
    if (Drupal.announce) {
      Drupal.announce(Drupal.t('Field updated with the AI suggestion.'));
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
    renderPreview(response.fields, response.taxonomy);
  };
})(Drupal);
