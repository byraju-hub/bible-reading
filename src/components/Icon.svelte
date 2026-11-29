<script>
  let { name, size = 22 } = $props();
  const PATHS = {
    back: 'M15 5l-7 7 7 7',
    next: 'M9 5l7 7-7 7',
    aa: 'M3 18l5-12 5 12M5 14h6M15 18l3-7 3 7M16 16h4',
    home: 'M4 11l8-7 8 7v8a1 1 0 0 1-1 1h-4v-6h-6v6H5a1 1 0 0 1-1-1z',
    book: 'M4 5.5A1.5 1.5 0 0 1 5.5 4H11v16H5.5A1.5 1.5 0 0 1 4 18.5zM20 5.5A1.5 1.5 0 0 0 18.5 4H13v16h5.5a1.5 1.5 0 0 0 1.5-1.5z',
    list: 'M9 6h11M9 12h11M9 18h11M4.5 6h.01M4.5 12h.01M4.5 18h.01',
    chart: 'M4 20V10M10 20V4M16 20v-7M21 20H3',
    user: 'M16 8a4 4 0 1 1-8 0 4 4 0 0 1 8 0M4 20c1.5-4 4.5-6 8-6s6.5 2 8 6',
    gear: 'M4 7h10M18 7h2M4 17h4M12 17h8M16 7a2 2 0 1 1-4 0 2 2 0 0 1 4 0M12 17a2 2 0 1 1-4 0 2 2 0 0 1 4 0',
    flag: 'M5 21V4M5 4h11l-2 4 2 4H5',
    path: 'M8 21c0-5 9-5 9-9s-9-3-9-8M8 3.5h.01',
    basket: 'M3 10h18l-2 10H5zM8 10c0-8 8-8 8 0',
    people: 'M12.500 8a3.500 3.500 0 1 1-7 0 3.500 3.500 0 0 1 7 0M2.500 20c1-8 12-8 13 0M16 5a3.400 3.400 0 0 1 0 6.500M18 14c2 1 3.400 3 3.600 6',
  };
</script>

<svg class="icon" width={size} height={size} viewBox="0 0 24 24" aria-hidden="true"><path d={PATHS[name]} /></svg>
