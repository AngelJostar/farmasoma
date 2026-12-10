import qrcode from '../hr-suite/assets/js/vendor/qrcode-generator.mjs';
document.querySelectorAll('[data-remission-qr]').forEach(element => {
    const code = qrcode(0, 'M');
    code.addData(element.dataset.remissionQr);
    code.make();
    const image = document.createElement('img');
    image.src = code.createDataURL(5, 8);
    image.alt = 'Código QR de la remisión';
    image.width = 180;
    image.height = 180;
    element.replaceChildren(image);
});
