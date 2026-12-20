/**
 * @file
 * AI Compose client behavior: reorder and remove preview sections.
 *
 * The authoritative spec lives in the hidden field the server populated; the
 * preview DOM is only its visual mirror. Reorder and remove operate on both in
 * lockstep by position, then write the spec back so Build re-validates exactly
 * what the editor sees. Fine text editing is deferred to the paragraph widget
 * after Build.
 *
 * @param {Object} Drupal
 *   The Drupal global object.
 * @param {Function} once
 *   Core's once() function, which marks elements so a behavior runs once each.
 */

((Drupal, once) => {
  const SPEC = '.apex-builder-compose__spec';
  const SECTION =
    '.apex-builder-compose__sections > .apex-builder-compose__section';

  /**
   * Announces a message to assistive technology (WCAG 2.1 AA 4.1.3).
   *
   * @param {string} message
   *   The status message to announce.
   */
  const announce = (message) => {
    if (Drupal.announce) {
      Drupal.announce(message);
    }
  };

  /**
   * The human bundle label shown on a section card.
   *
   * @param {HTMLElement} card
   *   The section card.
   *
   * @return {string}
   *   The section's bundle label, or a generic fallback.
   */
  const sectionLabel = (card) => {
    const el = card.querySelector('.apex-builder-compose__bundle');
    return el ? el.textContent.trim() : Drupal.t('section');
  };

  /**
   * Reads the current spec from the hidden field.
   *
   * @return {{sections: Array}}
   *   The spec, or an empty spec when absent or unparseable.
   */
  const readSpec = () => {
    const field = document.querySelector(SPEC);
    if (!field || !field.value) {
      return { sections: [] };
    }
    try {
      const spec = JSON.parse(field.value);
      return Array.isArray(spec.sections) ? spec : { sections: [] };
    } catch (err) {
      return { sections: [] };
    }
  };

  /**
   * Writes the spec back to the hidden field and refreshes the Build state.
   *
   * @param {{sections: Array}} spec
   *   The spec to store.
   */
  const writeSpec = (spec) => {
    const field = document.querySelector(SPEC);
    if (field) {
      field.value = JSON.stringify(spec);
    }
    // `updateBuildState` is defined below; it is bound by the time any event
    // handler calls this.
    // eslint-disable-next-line no-use-before-define
    updateBuildState(spec);
  };

  /**
   * The top-level section cards, in document order.
   *
   * @return {HTMLElement[]}
   *   The cards.
   */
  const cards = () => Array.from(document.querySelectorAll(SECTION));

  /**
   * Re-numbers the top-level cards' data-index after a change.
   */
  const reindex = () => {
    cards().forEach((card, i) => {
      card.setAttribute('data-index', String(i));
    });
  };

  /**
   * Enables or disables the Build and Append buttons for the current spec.
   *
   * @param {{sections: Array}} spec
   *   The current spec.
   */
  const updateBuildState = (spec) => {
    const has = spec.sections.length > 0;
    ['.apex-builder-compose__build', '.apex-builder-compose__append'].forEach(
      (sel) => {
        const button = document.querySelector(sel);
        if (button) {
          button.disabled = !has;
        }
      },
    );
  };

  /**
   * Moves a section up or down, in both the spec and the DOM.
   *
   * @param {HTMLElement} card
   *   The section card.
   * @param {number} delta
   *   -1 to move up, 1 to move down.
   */
  const move = (card, delta) => {
    const list = cards();
    const from = list.indexOf(card);
    const to = from + delta;
    if (from < 0 || to < 0 || to >= list.length) {
      return;
    }

    const spec = readSpec();
    const [moved] = spec.sections.splice(from, 1);
    spec.sections.splice(to, 0, moved);

    if (delta < 0) {
      card.parentNode.insertBefore(card, list[to]);
    } else {
      card.parentNode.insertBefore(card, list[to].nextSibling);
    }

    reindex();
    writeSpec(spec);
    announce(Drupal.t('@section moved.', { '@section': sectionLabel(card) }));
  };

  /**
   * Removes a section from both the spec and the DOM.
   *
   * @param {HTMLElement} card
   *   The section card.
   */
  const remove = (card) => {
    const list = cards();
    const from = list.indexOf(card);
    if (from < 0) {
      return;
    }
    const label = sectionLabel(card);
    const neighbor = list[from + 1] || list[from - 1] || null;

    const spec = readSpec();
    spec.sections.splice(from, 1);
    card.remove();

    reindex();
    writeSpec(spec);
    announce(Drupal.t('@section removed.', { '@section': label }));

    // Keep focus in the panel: move it to a neighboring section's Remove
    // control, or the Generate button once the last section is gone.
    const focusTarget =
      (neighbor &&
        neighbor.querySelector('.apex-builder-compose__control--remove')) ||
      document.querySelector('.apex-builder-compose__generate');
    if (focusTarget) {
      focusTarget.focus();
    }
  };

  /**
   * Asks the server to rewrite one section, via the hidden Ajax trigger.
   *
   * @param {HTMLElement} card
   *   The section card to regenerate.
   */
  const regenerate = (card) => {
    const index = card.getAttribute('data-index');
    const field = document.querySelector('.apex-builder-compose__regen-index');
    const trigger = document.querySelector('.apex-builder-compose__regenerate');
    if (index === null || !field || !trigger) {
      return;
    }
    field.value = index;
    trigger.dispatchEvent(new MouseEvent('mousedown'));
    trigger.click();
  };

  /**
   * Builds an accessible control button.
   *
   * @param {string} label
   *   The visible button text.
   * @param {string} ariaLabel
   *   The accessible name — the visible label plus the section it acts on, so
   *   repeated controls are distinguishable (WCAG 2.4.6) while still containing
   *   the visible text (WCAG 2.5.3 Label in Name).
   * @param {string} variant
   *   The BEM modifier suffix.
   * @param {Function} onClick
   *   The click handler.
   *
   * @return {HTMLButtonElement}
   *   The button.
   */
  const controlButton = (label, ariaLabel, variant, onClick) => {
    const button = document.createElement('button');
    button.type = 'button';
    // Use Drupal's own button classes so the admin theme colors them (in
    // light and dark); this file only lays them out. Remove is destructive.
    const danger = variant === 'remove' ? ' button--danger' : '';
    button.className = `button button--small${danger} apex-builder-compose__control apex-builder-compose__control--${variant}`;
    button.textContent = label;
    button.setAttribute('aria-label', ariaLabel);
    button.addEventListener('click', onClick);
    return button;
  };

  /**
   * Adds reorder and remove controls to a top-level section card.
   *
   * @param {HTMLElement} card
   *   The section card.
   */
  const enhance = (card) => {
    const head = card.querySelector('.apex-builder-compose__section-head');
    if (!head) {
      return;
    }
    const name = sectionLabel(card);
    const withContext = (label) =>
      Drupal.t('@label (@section)', { '@label': label, '@section': name });
    const controls = document.createElement('div');
    controls.className = 'apex-builder-compose__section-actions';
    controls.append(
      controlButton(
        Drupal.t('Move up'),
        withContext(Drupal.t('Move up')),
        'up',
        () => move(card, -1),
      ),
      controlButton(
        Drupal.t('Move down'),
        withContext(Drupal.t('Move down')),
        'down',
        () => move(card, 1),
      ),
      controlButton(
        Drupal.t('Regenerate'),
        withContext(Drupal.t('Regenerate')),
        'regenerate',
        () => regenerate(card),
      ),
      controlButton(
        Drupal.t('Remove'),
        withContext(Drupal.t('Remove')),
        'remove',
        () => remove(card),
      ),
    );
    head.appendChild(controls);
  };

  Drupal.behaviors.apexBuilderCompose = {
    attach(context) {
      once('apex-compose-card', SECTION, context).forEach(enhance);
      updateBuildState(readSpec());
    },
  };
})(Drupal, once);
