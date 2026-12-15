import './bootstrap';

// Иконки Font Awesome (переключатель темы): карта иконок + solid-шрифт.
import '@fortawesome/fontawesome-free/css/fontawesome.min.css';
import '@fortawesome/fontawesome-free/css/solid.min.css';

import Alpine from 'alpinejs';

import productCard from './product-card';

window.Alpine = Alpine;

Alpine.data('productCard', productCard);

Alpine.start();
