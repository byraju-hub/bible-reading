<script>
  import { onMount } from 'svelte';
  import { get } from '../../lib/api.js';
  import { FRUITS } from '../../lib/game.js';
  import Fruit from '../../components/Fruit.svelte';

  let data = $state(null);
  let error = $state('');
  onMount(async () => {
    try { data = await get('/game/basket'); } catch (e) { error = e.message; }
  });
</script>

<h1>내 과일 바구니</h1>
{#if error}
  <p class="msg err">{error}</p>
{:else if !data}
  <p class="muted">불러오는 중…</p>
{:else}
  <div class="tri">
    <div class="hi"><b>{data.earned}</b><span>읽어서 모은 열매</span></div>
    <div><b>{data.sent}</b><span>선물한 열매</span></div>
    <div><b>{data.received}</b><span>받은 열매</span></div>
  </div>
  <ul class="fruits">
    {#each FRUITS as f, i}
      <li class:none={!data.have[i]}><Fruit id={i} size={56} /><b>{f.name}</b><span>{f.fruit} {data.have[i]}</span></li>
    {/each}
  </ul>
  <p class="fine center-text">지금 가진 열매 {data.total}개</p>
  <a class="gbtn pink" href="#/gift">열매 선물하기</a>
  <p class="fine">통독표의 하루 분량을 오후 2시 전에 마치면 열매 2개, 그 뒤 밤 12시까지는 1개를 받아요(하루 세 분량까지). 7일 연속이 될 때마다 1개를 더 받아요. 선물해도 ‘읽어서 모은 열매’는 줄지 않아요.</p>
{/if}
