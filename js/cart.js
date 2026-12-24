// ==================================================
// سبد خرید سمت کلاینت (برای نمایش سریع)
// توجه: مبلغ نهایی همیشه توسط بک‌اند در زمان ثبت سفارش
// از روی قیمت واقعی دیتابیس محاسبه می‌شود. این فقط برای
// تجربه کاربری (نمایش سریع در مرورگر) است.
// ==================================================
const CART_KEY = 'pinkberry_cart';

function cartGet() {
  try {
    return JSON.parse(localStorage.getItem(CART_KEY)) || [];
  } catch (e) {
    return [];
  }
}

function cartSave(items) {
  localStorage.setItem(CART_KEY, JSON.stringify(items));
  updateCartBadge();
}

function cartAdd(productId, quantity = 1) {
  const items = cartGet();
  const existing = items.find((i) => i.product_id === productId);
  if (existing) {
    existing.quantity += quantity;
  } else {
    items.push({ product_id: productId, quantity });
  }
  cartSave(items);
}

function cartSetQuantity(productId, quantity) {
  let items = cartGet();
  if (quantity <= 0) {
    items = items.filter((i) => i.product_id !== productId);
  } else {
    const existing = items.find((i) => i.product_id === productId);
    if (existing) existing.quantity = quantity;
  }
  cartSave(items);
}

function cartRemove(productId) {
  cartSave(cartGet().filter((i) => i.product_id !== productId));
}

function cartClear() {
  cartSave([]);
}

function cartCount() {
  return cartGet().reduce((sum, i) => sum + i.quantity, 0);
}

function updateCartBadge() {
  const badge = document.getElementById('cart-badge');
  if (!badge) return;
  const count = cartCount();
  badge.textContent = count;
  badge.style.display = count > 0 ? 'flex' : 'none';
}

document.addEventListener('DOMContentLoaded', updateCartBadge);
