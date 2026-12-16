/** Interaction for configurable article-list components. */
(function () {
  'use strict';

  document.querySelectorAll('[data-hf-carousel]').forEach(function (carousel) {
    var slides = Array.from(carousel.querySelectorAll('.carousel-inner > .item'));
    var controls = Array.from(carousel.querySelectorAll('[data-slide-to]'));
    var status = carousel.querySelector('[data-hf-carousel-status]');
    var current = 0;

    if (slides.length < 2 || controls.length !== slides.length) return;

    function showSlide(index) {
      current = (index + slides.length) % slides.length;
      slides.forEach(function (slide, i) {
        var active = i === current;
        slide.classList.toggle('active', active);
        slide.hidden = !active;
        controls[i].setAttribute('aria-current', active ? 'true' : 'false');
        controls[i].parentElement.classList.toggle('active', active);
      });
      if (status) status.textContent = slides[current].getAttribute('aria-label');
    }

    carousel.addEventListener('click', function (event) {
      var control = event.target.closest('button[data-slide], button[data-slide-to]');
      if (!control) return;
      if (control.hasAttribute('data-slide-to')) {
        showSlide(Number(control.getAttribute('data-slide-to')));
      } else {
        showSlide(current + (control.getAttribute('data-slide') === 'next' ? 1 : -1));
      }
    });
    carousel.addEventListener('keydown', function (event) {
      if (event.key !== 'ArrowLeft' && event.key !== 'ArrowRight') return;
      event.preventDefault();
      showSlide(current + (event.key === 'ArrowRight' ? 1 : -1));
    });
  });

  document.querySelectorAll('.blogNotice [data-dismiss="alert"]').forEach(function (button) {
    button.addEventListener('click', function () {
      var notice = button.closest('.blogNotice');
      if (!notice) return;
      var parent = notice.parentElement;
      var next = parent && parent.querySelector('a[href], button, input');
      notice.remove();
      if (next && next.isConnected) next.focus();
    });
  });
}());
