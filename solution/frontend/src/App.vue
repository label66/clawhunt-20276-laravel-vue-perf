<script setup>
import { ref, shallowRef, computed, onMounted, onBeforeUnmount } from 'vue';

// REFERENCE SOLUTION — frontend half.
//  1. Windowed virtual scrolling: only the visible slice (+ overscan) is in
//     the DOM, so rendered rows stay <= ~30 no matter how many orders load.
//  2. 300 ms debounced search + AbortController: typing bursts collapse to
//     one request and stale responses can never overwrite newer results.
//  3. Module-level Intl.NumberFormat reuse; rows stored in a shallowRef.
const orders = shallowRef([]);
const search = ref('');
const total = ref(0);
const scrollTop = ref(0);

const ROW_H = 32;
const VIEW_H = 480;
const OVERSCAN = 6;
const moneyFmt = new Intl.NumberFormat('en-US', { style: 'currency', currency: 'USD' });

const startIndex = computed(() => Math.max(0, Math.floor(scrollTop.value / ROW_H) - OVERSCAN));
const visible = computed(() => {
  const count = Math.ceil(VIEW_H / ROW_H) + OVERSCAN * 2;
  return orders.value.slice(startIndex.value, startIndex.value + count);
});

let debounceTimer = null;
let inFlight = null;

async function load() {
  inFlight?.abort();
  inFlight = new AbortController();
  const params = new URLSearchParams({ per_page: '500', page: '1' });
  if (search.value) params.set('search', search.value);
  try {
    const res = await fetch(`/api/orders?${params}`, { signal: inFlight.signal });
    const body = await res.json();
    orders.value = body.data;
    total.value = body.meta.total;
    scrollTop.value = 0;
  } catch (err) {
    if (err.name !== 'AbortError') throw err;
  }
}

function onSearch(event) {
  search.value = event.target.value;
  clearTimeout(debounceTimer);
  debounceTimer = setTimeout(load, 300);
}

function onScroll(event) {
  scrollTop.value = event.target.scrollTop;
}

onMounted(load);
onBeforeUnmount(() => {
  clearTimeout(debounceTimer);
  inFlight?.abort();
});
</script>

<template>
  <main>
    <h1>Orders</h1>
    <input data-testid="search" placeholder="Search order number prefix, e.g. ORD-0001" @input="onSearch" />
    <p data-testid="total">{{ total }} orders</p>
    <div class="list" data-testid="list" @scroll="onScroll">
      <div class="spacer" :style="{ height: orders.length * ROW_H + 'px' }">
        <div
          v-for="(order, i) in visible"
          :key="order.id"
          class="row"
          data-testid="order-row"
          :style="{ transform: `translateY(${(startIndex + i) * ROW_H}px)` }"
        >
          <span>{{ order.order_number }}</span>
          <span>{{ order.status }}</span>
          <span>{{ order.customer?.name }}</span>
          <span>{{ order.items_count }} items / {{ order.items_quantity }} pcs</span>
          <span>{{ moneyFmt.format(order.total_cents / 100) }}</span>
          <span>{{ order.created_at?.slice(0, 10) }}</span>
          <span>{{ order.shipment ? order.shipment.carrier : '—' }}</span>
        </div>
      </div>
    </div>
  </main>
</template>

<style>
.list { height: 480px; overflow-y: auto; border: 1px solid #ccc; position: relative; }
.spacer { position: relative; }
.row { position: absolute; left: 0; right: 0; display: flex; gap: 16px; height: 32px; align-items: center; padding: 0 8px; font-family: monospace; }
input { width: 420px; padding: 6px; }
</style>
