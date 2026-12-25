// Aperçu de l'affiche, et réduction dans le navigateur avant l'envoi : une photo de téléphone passe même en connexion lente.
// Sans JavaScript, le fichier part tel quel et le serveur fait le même travail.
(() => {
  const champ = document.getElementById('affiche');
  const apercu = document.getElementById('apercu');
  if (!champ || !apercu) return;
  const COTE = 1600;
  champ.addEventListener('change', async () => {
    const fichier = champ.files[0];
    if (!fichier) return;
    apercu.src = URL.createObjectURL(fichier);
    apercu.hidden = false;
    if (fichier.size < 400 * 1024) return;
    const envoyer = champ.form.querySelector('button[value=enregistrer]');
    envoyer.disabled = true;
    try {
      const image = await createImageBitmap(fichier, { imageOrientation: 'from-image' });
      const r = Math.min(1, COTE / Math.max(image.width, image.height));
      const toile = document.createElement('canvas');
      toile.width = Math.round(image.width * r);
      toile.height = Math.round(image.height * r);
      const c = toile.getContext('2d');
      c.fillStyle = '#fff';
      c.fillRect(0, 0, toile.width, toile.height);
      c.drawImage(image, 0, 0, toile.width, toile.height);
      const blob = await new Promise((ok) => toile.toBlob(ok, 'image/jpeg', 0.88));
      if (blob && blob.size < fichier.size && champ.files[0] === fichier) {
        const lot = new DataTransfer();
        lot.items.add(new File([blob], 'affiche.jpg', { type: 'image/jpeg' }));
        champ.files = lot.files;
      }
    } catch { /* le serveur traitera le fichier d'origine */ } finally { envoyer.disabled = false; }
  });
})();
