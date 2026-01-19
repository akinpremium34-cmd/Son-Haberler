(function(){
  const key = 'haber_dark_mode';
  const prefers = window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches;
  const saved = localStorage.getItem(key);
  const isDark = saved ? saved === '1' : prefers;
  document.body.classList.toggle('dark', isDark);

  window.toggleDarkMode = function(){
    const next = !document.body.classList.contains('dark');
    document.body.classList.toggle('dark', next);
    localStorage.setItem(key, next ? '1' : '0');
  };

  window.confirmDelete = function(title){
    const t = title ? ('\n\n' + title) : '';
    return confirm('Silinsin mi?' + t);
  };
})();
