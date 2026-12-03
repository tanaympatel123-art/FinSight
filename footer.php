    </main>
    <footer class="footer">
        <div class="nav-container" style="min-height: auto; justify-content: center;">
            <p>&copy; <?= date('Y') ?> <strong>FinSight</strong> — Intelligent Personal Finance Planner &amp; Behavioral Guardrails.</p>
        </div>
    </footer>
    <script>
        (function () {
            const navToggle = document.getElementById('nav-toggle');
            const navWrapper = document.getElementById('nav-wrapper');
            if (navToggle && navWrapper) {
                navToggle.addEventListener('click', function () {
                    const isOpen = navWrapper.classList.toggle('open');
                    navToggle.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
                });
            }

            document.querySelectorAll('.password-toggle').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    const targetId = btn.getAttribute('data-target');
                    const input = document.getElementById(targetId);
                    if (!input) return;
                    const isPwd = input.type === 'password';
                    input.type = isPwd ? 'text' : 'password';
                    btn.setAttribute('aria-label', isPwd ? 'Hide password' : 'Show password');
                    btn.style.color = isPwd ? 'var(--primary-hover)' : 'var(--text-muted)';
                });
            });
        })();
    </script>
</body>
</html>
