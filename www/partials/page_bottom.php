    </div>
  </main>
</div>
<script>
  // Stesso tema della Todo (stessa chiave di localStorage).
  (function () {
    const KEY = 'chrome_todo_hub_theme_v1';
    const root = document.documentElement;
    root.setAttribute('data-theme', localStorage.getItem(KEY) || 'light');
    const btn = document.getElementById('themeToggleBtn');
    if (btn) {
      btn.addEventListener('click', () => {
        const next = root.getAttribute('data-theme') === 'dark' ? 'light' : 'dark';
        root.setAttribute('data-theme', next);
        localStorage.setItem(KEY, next);
      });
    }
  })();
</script>
</body>
</html>
