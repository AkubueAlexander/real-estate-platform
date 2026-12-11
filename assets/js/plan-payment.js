document.addEventListener('DOMContentLoaded', () => {
  document.querySelectorAll('.plan .cta').forEach((btn) => {
    btn.addEventListener('click', async (e) => {
      e.preventDefault();

      const planCard = btn.closest('.plan');
      const planId   = planCard.dataset.planId;


      const months = parseInt(planCard.dataset.billingMonths || '1', 10);

      const originalText = btn.textContent;
      setLoading(true);

      try {
        const res = await fetch('initiate-payment.php', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({ plan_id: planId, months: months }),
        });

        if (res.redirected) {
          window.location.href = res.url;
          return;
        }

        const data = await res.json();

        if (data.status === 'success' && data.link) {
          document.body.classList.add('page-fade-out');
          setTimeout(() => { window.location.href = data.link; }, 300);
        } else if (data.status === 'free') {
          document.body.classList.add('page-fade-out');
          setTimeout(() => {
            window.location.href = data.redirect || 'dashboard-agent.php';
          }, 300);
        } else {
          alert(data.message || 'Something went wrong, please try again.');
          setLoading(false);
        }
      } catch (err) {
        console.error('Payment request failed:', err);
        alert('Network error, please try again.');
        setLoading(false);
      }

      function setLoading(isLoading) {
        btn.classList.toggle('is-loading', isLoading);
        btn.textContent = isLoading ? 'Redirecting…' : originalText;
        btn.style.pointerEvents = isLoading ? 'none' : 'auto';
      }
    });
  });
});