<script setup>
import { ref, onMounted } from 'vue';

// BASELINE (slow) order list — the frontend half of the task.
// Problems, all intentional:
//  1. Renders every fetched row into the DOM (500 rows at once).
//  2. Search fires a request on every keystroke, never cancels in-flight
//     requests, so a slow earlier response can overwrite newer results.
//  3. Creates a new Intl.NumberFormat and re-parses dates per row per render.
const orders = ref([]);
const search = ref('');
const total = ref(0);

async function load() {
  const params = new URLSearchParams({ per_page: '500', page: '1' });
  if (search.value) params.set('search', search.value);
  const res = await fetch(`/api/orders?${params}`);
  const body = await res.json();
  orders.value = body.data;
  total.value = body.meta.total;
}

function onSearch(event) {
  search.value = event.target.value;
  load();
}

function money(cents) {
  return new Intl.NumberFormat('en-US', { style: 'currency', currency: 'USD' }).format(cents / 100);
}

function day(iso) {
  return new Date(iso).toISOString().slice(0, 10);
}

onMounted(load);
</script>

<template>
  <main>
    <h1>Orders</h1>
    <input data-testid="search" placeholder="Search order number prefix, e.g. ORD-0001" @input="onSearch" />
    <p data-testid="total">{{ total }} orders</p>
    <div class="list">
      <div v-for="order in orders" :key="order.id" class="row" data-testid="order-row">
        <span>{{ order.order_number }}</span>
        <span>{{ order.status }}</span>
        <span>{{ order.customer?.name }}</span>
        <span>{{ order.items_count }} items / {{ order.items_quantity }} pcs</span>
        <span>{{ money(order.total_cents) }}</span>
        <span>{{ day(order.created_at) }}</span>
        <span>{{ order.shipment ? order.shipment.carrier : '—' }}</span>
      </div>
    </div>
  </main>
</template>

<style>
.list { height: 480px; overflow-y: auto; border: 1px solid #ccc; }
.row { display: flex; gap: 16px; height: 32px; align-items: center; padding: 0 8px; font-family: monospace; }
input { width: 420px; padding: 6px; }
</style>
