/* Forma de pago «A cuenta» en la página de pago de WooCommerce (bloques). */
(function () {
  const { registerPaymentMethod } = window.wc.wcBlocksRegistry;
  const { getSetting } = window.wc.wcSettings;
  const { createElement: h } = window.wp.element;
  const { decodeEntities } = window.wp.htmlEntities;
  const s = getSetting('okalma_cuenta_data', {});
  const titulo = decodeEntities(s.title || 'A cuenta');
  const Contenido = () => h('p', null, decodeEntities(s.description || ''));
  registerPaymentMethod({
    name: 'okalma_cuenta',
    label: h('span', null, titulo),
    ariaLabel: titulo,
    content: h(Contenido),
    edit: h(Contenido),
    canMakePayment: () => true,
    supports: { features: s.supports || ['products'] },
  });
})();
