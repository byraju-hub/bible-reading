<script>
  import { onMount } from 'svelte';
  import { post } from '../lib/api.js';
  import { app, prefs, toast } from '../lib/state.svelte.js';
  import { blocked, pushState, enablePush, disablePush } from '../lib/push.js';

  let push = $state(null);
  let why = $state(blocked());
  let busy = $state(false);

  // 서버에 알림 기능이 없거나 연결이 끊겼으면 칸을 보이지 않는다
  onMount(async () => { try { push = await pushState(); } catch { /* 그대로 둔다 */ } });

  async function toggle() {
    busy = true;
    try {
      if (push.on) await disablePush();
      else {
        await enablePush(push.key, app.user.id);
        await post('/push/test');
      }
      push = await pushState();
      toast(push.on ? '알림을 켰습니다. 시험 알림을 보냈어요.' : '이 기기의 알림을 껐습니다.');
    } catch (e) {
      toast(e.message);
      try { push = await pushState(); } catch { /* 연결되면 다시 */ }
    } finally {
      why = blocked();
      busy = false;
    }
  }
  async function save(change) {
    try {
      push = { ...push, ...(await post('/push/prefs', change)) };
      toast('저장했습니다.');
    } catch (e) { toast(e.message); }
  }
</script>

{#if push}
  <section class="card pad">
    <h2>알림</h2>
    {#if why === 'install'}
      <p class="muted small">아이폰에서는 홈 화면에 추가한 앱에서만 알림을 켤 수 있습니다. Safari의 공유 메뉴에서 ‘홈 화면에 추가’를 누른 뒤, 새로 생긴 아이콘으로 열어 주세요. (iOS 16.4 이상)</p>
    {:else if why === 'browser'}
      <p class="muted small">이 브라우저에서는 알림을 받을 수 없습니다. 크롬이나 삼성 인터넷으로 열어 주세요.</p>
    {:else if why === 'denied'}
      <p class="muted small">이 기기에서 알림이 막혀 있습니다. 휴대폰 설정의 알림에서 이 앱(또는 브라우저)을 허용한 뒤 다시 열어 주세요.</p>
    {:else}
      {#if push.on}
        {#if push.scheduled}
          <label class="check"><input type="checkbox" checked={push.daily} onchange={(e) => save({ daily: e.target.checked })} />매일 읽기 알림</label>
          {#if push.daily}
            <label class="inp">알림 시각<input type="time" value={push.daily_at} onchange={(e) => e.target.value && save({ daily_at: e.target.value })} /></label>
          {/if}
          <p class="muted small">오늘 분량이 남아 있을 때만 알려 드립니다. 정한 시각보다 조금 늦게 올 수 있어요.</p>
        {/if}
        {#if prefs().mode === 'character'}
          <label class="check"><input type="checkbox" checked={push.gift} onchange={(e) => save({ gift: e.target.checked })} />열매 선물을 받으면 알림</label>
        {/if}
      {:else}
        <p class="muted small">{push.scheduled ? '오늘 읽을 말씀과 열매 선물을' : '열매 선물이 오면'} 휴대폰 알림으로 알려 드립니다. 기기마다 따로 켭니다.</p>
      {/if}
      <button class="btn block" class:ghost={push.on} disabled={busy} onclick={toggle}>{push.on ? '이 기기의 알림 끄기' : '알림 켜기'}</button>
    {/if}
    {#if push.last_tick !== undefined}
      <p class="muted small gap">관리자용: 매일 알림의 마지막 예약 실행 {push.last_tick ? push.last_tick.slice(0, 16) : '없음'}</p>
    {/if}
  </section>
{/if}
