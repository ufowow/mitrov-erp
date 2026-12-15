import './bootstrap';

import Alpine from 'alpinejs';

import productCard from './product-card';

window.Alpine = Alpine;

Alpine.data('productCard', productCard);

Alpine.start();
