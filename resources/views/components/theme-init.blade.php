{{-- Тема (спека §8): светлая по умолчанию, тёмная — переключателем.
     Класс `.dark` на <html> ставится до отрисовки страницы, чтобы не мигало светлыми стилями.
     Подключается в head обоих лейаутов (app и guest), выбор хранит theme-toggle. --}}
<script>
    document.documentElement.classList.toggle('dark', localStorage.getItem('theme') === 'dark');
</script>
