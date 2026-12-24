// ==================================================
// توابع مشترک رندر کارت محصول
// ==================================================
function pbAssetUrl(path) {
  if (!path) return `${window.__pbPrefix || ''}assets/images/placeholder-product.svg`;
  const value = String(path).trim();

  // آدرس کامل یا داده‌های inline را دست‌نخورده نگه می‌داریم.
  if (/^(?:https?:)?\/\//i.test(value) || /^(?:data:|blob:)/i.test(value)) return value;

  // مسیرهای ریشه‌ای را مستقیماً استفاده می‌کنیم.
  if (value.startsWith('/')) return value;

  // مسیرهای پروژه را نسبت به ریشه پروژه resolve می‌کنیم.
  return `${window.__pbPrefix || ''}${value.replace(/^\.\//, '')}`;
}

function renderProductCard(p) {
  const img = pbAssetUrl(p.image);
  const placeholder = pbAssetUrl('assets/images/placeholder-product.svg');
  const hasDiscount = Number(p.discount_percent) > 0;
  return `
    <a href="${window.__pbPrefix || ''}product.html?slug=${encodeURIComponent(p.slug)}" class="product-card" onclick="trackClick(${p.id})">
      <div class="thumb">
        ${hasDiscount ? `<span class="discount-tag">${p.discount_percent}% تخفیف</span>` : ''}
        <img src="${img}" alt="${escapeHtml(p.name)}" loading="lazy" onerror="this.src='${placeholder}'">
      </div>
      <div class="info">
        <p class="name">${escapeHtml(p.name)}</p>
        ${
          p.in_stock
            ? `<div class="price-row">
                 ${hasDiscount ? `<span class="price-old">${formatPrice(p.price)}</span>` : ''}
                 <span class="price-now">${formatPrice(p.final_price)}</span>
               </div>`
            : '<span class="out-of-stock">ناموجود</span>'
        }
      </div>
    </a>`;
}

function trackClick(id) {
  api.post('products/track_click.php', { product_id: id }).catch(() => {});
}
