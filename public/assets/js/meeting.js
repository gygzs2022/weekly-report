document.addEventListener('keydown', function (e) {
  var chips = Array.prototype.slice.call(document.querySelectorAll('.meeting-chip'));
  if (!chips.length) { return; }
  var current = chips.findIndex(function (c) { return c.classList.contains('active'); });
  if (e.key === 'ArrowRight' && current < chips.length - 1) { location.href = chips[current + 1].getAttribute('href'); }
  if (e.key === 'ArrowLeft' && current > 0) { location.href = chips[current - 1].getAttribute('href'); }
  if (e.key === 'f' || e.key === 'F') { toggleFullscreen(); }
});

function toggleFullscreen() {
  if (!document.fullscreenElement) {
    document.documentElement.requestFullscreen();
  } else {
    document.exitFullscreen();
  }
}
