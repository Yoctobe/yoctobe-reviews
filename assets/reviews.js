/*
 * Opens a source on click; Google review texts load only then.
 * The Google score and count are kept in the visitor's browser for a day. Google's terms forbid
 * caching its content, so this is the site owner's decision: see README.
 */
(() => {
  const SCORE_CACHE = 'yoctobe-reviews-google-score';
  const SCORE_CACHE_MS = 24 * 60 * 60 * 1000;
  let library;

  const loadPlaces = ({ key }, language) => {
    library ??= new Promise((resolve, reject) => {
      const ready = () => google.maps.importLibrary('places').then(resolve, reject);
      if (window.google?.maps?.importLibrary) {
        ready();
        return;
      }
      window.yoctobeReviewsReady = ready;
      const script = document.createElement('script');
      script.src = `https://maps.googleapis.com/maps/api/js?${new URLSearchParams({
        key, language, loading: 'async', callback: 'yoctobeReviewsReady',
      })}`;
      script.onerror = reject;
      document.head.append(script);
    });
    return library;
  };

  const element = (tag, name, ...children) => {
    const node = document.createElement(tag);
    if (name) node.className = `yoctobe-reviews__${name}`;
    node.append(...children.filter(Boolean));
    return node;
  };

  const link = (href, name, ...children) => {
    const node = element(href ? 'a' : 'span', name, ...children);
    if (href) Object.assign(node, { href, target: '_blank', rel: 'noopener' });
    return node;
  };

  const button = (name, label, onClick) => {
    const node = element('button', name, label);
    node.type = 'button';
    node.addEventListener('click', onClick);
    return node;
  };

  const stars = (rating, label) => {
    const node = element('span', 'stars', '★★★★★');
    node.style.setProperty('--yr-score', `${(rating / 5) * 100}%`);
    node.setAttribute('role', 'img');
    node.setAttribute('aria-label', label.replace('%s', rating));
    return node;
  };

  const avatar = ({ displayName, photoURI }) => {
    if (!photoURI) return element('span', 'avatar', displayName.charAt(0));
    const image = element('img', 'avatar');
    Object.assign(image, { src: photoURI, alt: '', loading: 'lazy', referrerPolicy: 'no-referrer' });
    return image;
  };

  const card = (review, { text }) => {
    const author = review.authorAttribution;
    const node = element(
      'li',
      'card',
      element(
        'div',
        'author',
        avatar(author),
        element('span', 'identity', link(author.uri, 'name', author.displayName), element('span', 'date', review.relativePublishTimeDescription ?? '')),
      ),
      stars(review.rating, text.stars),
      review.text && element('blockquote', 'quote', review.text),
      review.googleMapsURI && link(review.googleMapsURI, 'source', text.source),
    );
    return node;
  };

  /** Clamps a long quote; the toggle shows only when text is cut off. */
  const collapse = (quote, { more, less }) => {
    const toggle = button('more', more, () => {
      const open = quote.classList.toggle('yoctobe-reviews__quote--open');
      toggle.textContent = open ? less : more;
      toggle.setAttribute('aria-expanded', open);
    });
    toggle.setAttribute('aria-expanded', 'false');
    toggle.hidden = true;
    quote.after(toggle);
    new ResizeObserver(() => {
      if (!quote.classList.contains('yoctobe-reviews__quote--open')) {
        toggle.hidden = quote.scrollHeight <= quote.clientHeight + 1;
      }
    }).observe(quote);
  };

  const carousel = (track, { previous, next }) => {
    const arrow = (label, direction) => {
      const node = button('arrow', '', () => {
        track.scrollBy({ left: direction * track.firstElementChild.getBoundingClientRect().width, behavior: 'smooth' });
      });
      node.setAttribute('aria-label', label);
      node.dataset.direction = direction;
      return node;
    };
    const controls = element('div', 'controls', arrow(previous, -1), arrow(next, 1));
    track.after(controls);
    new ResizeObserver(() => {
      controls.hidden = track.scrollWidth <= track.clientWidth + 1;
    }).observe(track);
  };

  const paintScore = (section, { rating, count }, { language, text, showCount }) => {
    const score = section.querySelector('.yoctobe-reviews__score-card[data-platform="google"]');
    const value = score.querySelector('.yoctobe-reviews__score');
    if (!value || !rating) return;
    value.textContent = rating.toLocaleString(language, { minimumFractionDigits: 1, maximumFractionDigits: 1 });
    score.querySelector('.yoctobe-reviews__stars').style.setProperty('--yr-score', `${rating * 20}%`);
    // The live score must not put the review count back on a page that asked for it hidden.
    const label = count === 1 ? text.googleCountOne : text.googleCount;
    score.querySelector('.yoctobe-reviews__label').textContent = showCount
      ? label.replace('%s', count.toLocaleString(language))
      : text.google;
  };

  /** The browser may refuse storage (private mode, blocked cookies); the score is then fetched again. */
  const cachedScore = (placeId) => {
    try {
      const saved = JSON.parse(localStorage.getItem(SCORE_CACHE));
      return saved?.placeId === placeId && Date.now() - saved.at < SCORE_CACHE_MS ? saved : null;
    } catch {
      return null;
    }
  };

  const cacheScore = (score) => {
    try {
      localStorage.setItem(SCORE_CACHE, JSON.stringify({ ...score, at: Date.now() }));
    } catch {
      // Storage unavailable: nothing to do.
    }
  };

  /** One request to Google; also refreshes the score shown and cached. */
  const fetchPlace = async (section, config, extraFields = []) => {
    const { Place } = await loadPlaces(config.google, config.language);
    const { placeId } = config.google;
    const place = new Place({ id: placeId, requestedLanguage: config.language });
    await place.fetchFields({ fields: ['rating', 'userRatingCount', ...extraFields] });
    const score = { placeId, rating: place.rating, count: place.userRatingCount };
    paintScore(section, score, config);
    if (place.rating) cacheScore(score);
    return place;
  };

  /** Until Google answers, or if it does not, the score saved in WordPress stays. */
  const refreshScore = async (section, config) => {
    const saved = cachedScore(config.google.placeId);
    if (saved) {
      paintScore(section, saved, config);
      return;
    }
    try {
      await fetchPlace(section, config);
    } catch (error) {
      console.warn('Yoctobe Reviews: Google score unavailable.', error);
    }
  };

  /** Review texts, once per page view; a failure is retried on the next click. */
  const loadGoogle = async (section, panel, config) => {
    if (panel.dataset.loaded) return;
    panel.dataset.loaded = 'true';
    const notice = panel.querySelector('.yoctobe-reviews__notice');
    try {
      const place = await fetchPlace(section, config, ['reviews']);
      const cards = (place.reviews ?? []).map((review) => card(review, config));
      panel.querySelector('.yoctobe-reviews__cards').replaceChildren(...cards);
      cards.forEach((node) => node.querySelectorAll('.yoctobe-reviews__quote').forEach((quote) => collapse(quote, config.text)));
      notice.textContent = config.text.notice;
      notice.hidden = !cards.length;
    } catch (error) {
      console.warn('Yoctobe Reviews: Google reviews unavailable.', error);
      delete panel.dataset.loaded;
      notice.textContent = config.text.unavailable;
      notice.hidden = false;
    }
  };

  /** Refreshes the Google score when the section nears the screen. */
  const observer = new IntersectionObserver((entries) => {
    entries.filter((entry) => entry.isIntersecting).forEach(({ target }) => {
      observer.unobserve(target);
      refreshScore(target, JSON.parse(target.dataset.config));
    });
  }, { rootMargin: '300px' });

  const init = (section) => {
    const config = JSON.parse(section.dataset.config);
    const scores = section.querySelectorAll('button[aria-controls]');
    const others = section.querySelector('.yoctobe-reviews__others');
    const panels = section.querySelectorAll('.yoctobe-reviews__panel');

    const show = (score) => {
      scores.forEach((other) => other.setAttribute('aria-expanded', other === score));
      panels.forEach((panel) => { panel.hidden = panel.id !== score?.getAttribute('aria-controls'); });
    };

    scores.forEach((score) => score.addEventListener('click', () => {
      const open = score.getAttribute('aria-expanded') !== 'true';
      show(open ? score : null);
      if (open && score.dataset.platform === 'google') {
        loadGoogle(section, document.getElementById(score.getAttribute('aria-controls')), config);
      }
    }));

    others?.addEventListener('click', () => {
      const open = others.getAttribute('aria-expanded') !== 'true';
      others.setAttribute('aria-expanded', open);
      others.textContent = open ? config.text.fewer : config.text.others;
      section.querySelectorAll('[data-extra]').forEach((score) => { score.hidden = !open; });
      show(null);
    });

    section.querySelectorAll('.yoctobe-reviews__quote').forEach((quote) => collapse(quote, config.text));
    section.querySelectorAll('.yoctobe-reviews__cards').forEach((track) => carousel(track, config.text));
    if (config.google) observer.observe(section);
  };

  document.querySelectorAll('.yoctobe-reviews').forEach(init);
})();
