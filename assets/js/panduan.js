// Script khusus page: Panduan Pemakaian
// Tandai bahwa panduan sudah pernah dibuka, supaya pengingat di Dashboard tidak muncul lagi.
try { localStorage.setItem('panduan-dibaca', '1'); } catch (e) { /* storage tidak tersedia */ }
