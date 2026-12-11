<?php if (isset($_SESSION['success'])): ?>
    <div id="toast-success" 
         style="position: fixed; top: 1.25rem; right: 1.25rem; z-index: 500000000; display: flex; align-items: center; max-width: 20rem; padding: 1rem; background-color: #22c55e; color: #ffffff; border-radius: 0.5rem; box-shadow: 0 10px 15px -3px rgba(0,0,0,0.1), 0 4px 6px -4px rgba(0,0,0,0.1); animation: fade-in-down 0.4s ease-out; transition: opacity 0.5s ease, transform 0.5s ease;">
        <svg style="width: 1.25rem; height: 1.25rem; margin-right: 0.5rem; color: #ffffff;" fill="none" stroke="currentColor" stroke-width="2"
             viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round"
                  d="M5 13l4 4L19 7"/>
        </svg>
        <span style="font-size: 0.875rem; line-height: 1.25rem; font-weight: 500;">
            <?php echo htmlspecialchars($_SESSION['success']); ?>
        </span>
    </div>

    <script>
        // Automatically hide the toast after 5 seconds
        setTimeout(() => {
            const toast = document.getElementById('toast-success');
            if (toast) {
                toast.style.opacity = '0';
                toast.style.transform = 'translateY(0.5rem)';
                setTimeout(() => toast.remove(), 500); // remove after transition
            }
        }, 5000);
    </script>

    <style>
        @keyframes fade-in-down {
            from {
                opacity: 0;
                transform: translateY(-10px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }
    </style>

    <?php unset($_SESSION['success']); // clear it after showing ?>
<?php endif; ?>