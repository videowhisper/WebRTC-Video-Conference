/** A short WordPress authorization window for the booked meeting's media. */
export function createBookingLease(config, onEnded) {
  let renewal, expiry, pending, controller;
  let closed = false;

  function stop() {
    closed = true;
    clearTimeout(renewal);
    clearTimeout(expiry);
    controller?.abort();
  }

  function expire() {
    if (closed) return;
    stop();
    onEnded();
  }

  const check = () => {
    if (closed) return Promise.resolve(false);
    if (pending) return pending;
    const sentAt = performance.now();
    controller = new AbortController();
    const timeout = setTimeout(() => controller.abort(), 3500);
    pending = (async () => {
      try {
        const endpoint = new URL(config.url, window.location.href);
        if (endpoint.origin !== window.location.origin) throw new Error('Invalid booking endpoint');
        const response = await fetch(endpoint, {
          method: 'POST', credentials: 'same-origin', cache: 'no-store', redirect: 'error', signal: controller.signal,
          body: new URLSearchParams({
            action: 'vwconf_booking_check', meeting: config.meeting, revision: config.revision, seat: config.seat, _wpnonce: config.nonce,
          }),
        });
        if (!response.ok) throw new Error('Booking authorization denied');
        const result = await response.json();
        if (closed) return false;
        const windowMs = result?.data?.milliseconds;
        if (!result.success || !Number.isInteger(windowMs) || windowMs < 1 || windowMs > 5000) throw new Error('Invalid booking authorization');
        const remaining = sentAt + windowMs - performance.now();
        if (remaining <= 0) throw new Error('Booking authorization expired');
        clearTimeout(renewal);
        clearTimeout(expiry);
        expiry = setTimeout(expire, remaining);
        renewal = setTimeout(check, 2000);
        return true;
      } catch {
        expire();
        return false;
      } finally {
        clearTimeout(timeout);
        pending = null;
      }
    })();
    return pending;
  };

  return { check, stop };
}
