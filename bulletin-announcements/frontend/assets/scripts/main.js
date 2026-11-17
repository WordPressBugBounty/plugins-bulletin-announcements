// FEATURES
// Markdown is rendered server-side since 3.17 (BULLETINWP_Markdown).
import helpers from './util/helpers';

const main = () => {
  jQuery(document).ready(function ($) {
    const bulletinWPContainer = $(`#${window.BULLETINWP['pluginSlug']}-generator`);
    if (bulletinWPContainer) {
      const bulletinWP = bulletinWPContainer.find(`.${window.BULLETINWP['pluginSlug']}-bulletins`);

      bulletinWP.each(function() {
        const _this = $(this);

        if (_this.hasClass(`${window.BULLETINWP['pluginSlug']}-placement-top`)) {
          const headerBannerStyle = _this.data('header-banner-style');
          const headerSelector = _this.data('fixed-header-selector') ? _this.data('fixed-header-selector') : 'header, .header, .nav';
          const $headerSelector = $(headerSelector);

          if ($headerSelector.length > 0) {
            switch (headerBannerStyle) {
              case 'above-header':
                $headerSelector.first().before(_this);
                break;
              case 'below-header':
                $headerSelector.first().after(_this);
                break;
              default:
                $('body').prepend(_this);
            }
          } else {
            // eslint-disable-next-line no-console
            console.warn(`[${window.BULLETINWP['pluginSlug']}: WARNING] The selector {${_this.data('fixed-header-selector')}} doesn't seem to exist on this page.-- setting will default to {header, .header, .nav}`);

            // fallback to common header selectors
            if ( $('header, .header, .nav').length > 0 ) {
              $('header, .header, .nav').first().before(_this);
            } else {
              $('body').prepend(_this);
            }
          }
        } else {
          $('body').prepend(_this);
        }
      });
    }

    // Top bulletins rendered in place at wp_body_open (3.17+) already sit above
    // the header, so they stay put: moving them after load shifts the page.
    // Sites that need the bar directly before the header element can opt back
    // in with the `bulletinwp_move_above_header_bars` filter.
    if (window.BULLETINWP['moveAboveHeaderBars']) {
      $(`.${window.BULLETINWP['pluginSlug']}-bulletins.${window.BULLETINWP['pluginSlug']}-placement-top`)
        .not(`#${window.BULLETINWP['pluginSlug']}-generator *`)
        .each(function() {
          const _this = $(this);

          if (_this.data('header-banner-style') !== 'above-header') {
            return;
          }

          const headerSelector = _this.data('fixed-header-selector') ? _this.data('fixed-header-selector') : 'header, .header, .nav';
          const $header = $(headerSelector).first();

          if ($header.length) {
            $header.before(_this);
          }
        });
    }

    const bulletinwpBulletins = $(`.${window.BULLETINWP['pluginSlug']}-bulletins`);
    if (bulletinwpBulletins.length) {
      bulletinwpBulletins.each(function() {
        const _this = $(this);
        const domElement = _this.get(0);
        const siteHasFixedHeader = _this.data('site-has-fixed-header');
        const headerBannerStyle = _this.data('header-banner-style');

        // Check dismiss cookie
        const bulletinItem = _this.find(`.${window.BULLETINWP['pluginSlug']}-bulletin-item`);
        const bulletinItemID = bulletinItem.data('id');
        const cookieExpiryName = `${window.BULLETINWP['pluginSlug']}-dismiss-expiry[${bulletinItemID}]`;

        helpers.docLocalStorage.checkExpiryItem(cookieExpiryName);

        // If dismissed don't adjust position
        if (helpers.docLocalStorage.getItem(cookieExpiryName)) {
          return;
        }

        if (!_this.hasClass(`${window.BULLETINWP['pluginSlug']}-init`)) {
          _this.addClass(`${window.BULLETINWP['pluginSlug']}-init`);
        }

        // Header Banner Scroll -- fixed
        if ( _this.hasClass(`${window.BULLETINWP['pluginSlug']}-placement-top`)) {
          const headerBannerScroll = _this.data('header-banner-scroll');

          const hasAdminBar = $('body').hasClass('admin-bar');
          let adminBarHeight = 0;

          if ($(window).width() >= 783) {
            adminBarHeight = hasAdminBar ? 32 : 0;
          }

          if (headerBannerScroll === 'fixed') {
            domElement.style.top = adminBarHeight + 'px';

            if (siteHasFixedHeader) {
              const fixedHeaderSelector = _this.data('fixed-header-selector') ? _this.data('fixed-header-selector') : 'header, .header, .nav';
              const selectedElement = $(fixedHeaderSelector).first();
              const selectedElementDOM = selectedElement.get(0);

              // The configured header selector may not exist on this page.
              if (!selectedElementDOM) {
                return;
              }

              // Get position type of header selector -- determine if sticky or fixed
              const selectedElementDOMStylePosition = window.getComputedStyle(selectedElementDOM).position;
              if (selectedElementDOMStylePosition === 'sticky' || selectedElementDOMStylePosition === 'fixed') {
                // Only set position if not already sticky
                if (window.getComputedStyle(domElement).position !== 'sticky') {
                  domElement.style.position = selectedElementDOMStylePosition;
                }
              }

              // Set top position if below or above selector header
              if (headerBannerStyle === 'below-header') {
                const topPosition = selectedElement.outerHeight() + adminBarHeight;
                domElement.style.top = topPosition + 'px';
              } else {
                const computedTop = parseInt(window.getComputedStyle(selectedElementDOM).top) ? parseInt(window.getComputedStyle(selectedElementDOM).top) : 0;
                let newTop = _this.outerHeight() + computedTop;

                // Edge case: sticky has no defined top position
                if (computedTop === 0) {
                  newTop += adminBarHeight;
                }

                selectedElementDOM.style.top = newTop + 'px';
              }
            }
          } else {
            /**
             * WARNING: adds margin top if banner is not fixed -- may break some sites
             */
            if (siteHasFixedHeader) {
              const fixedHeaderSelector = _this.data('fixed-header-selector') ? _this.data('fixed-header-selector') : 'header, .header, .nav';
              const selectedElement = $(fixedHeaderSelector).first();
              const selectedElementDOM = selectedElement.get(0);

              // Only apply to `position: fixed` (and only if the selector exists here) as `sticky` has kind off a placeholder height
              if (selectedElementDOM && window.getComputedStyle(selectedElementDOM).position === 'fixed') {
                const topMargin = selectedElement.outerHeight();
                domElement.style.marginTop = topMargin + 'px';
              }
            }
          }
        }

        // Sticky footer and float bottom
        if (
          _this.hasClass(`${window.BULLETINWP['pluginSlug']}-placement-sticky-footer`) ||
          _this.hasClass(`${window.BULLETINWP['pluginSlug']}-placement-float-bottom`)
        ) {
          $(window).scroll(function() {
            const totalHeight = $(window).scrollTop() + $(window).height() + _this.height();

            if (totalHeight >= $(document).height()) {
              _this.fadeOut('300');
            } else {
              _this.fadeIn('300');
            }
          });
        }
      });
    }
  });
};

export default main;
