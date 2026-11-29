<script>
  // 일반 버전의 공동 통독 참여자 현황(같은 공동 통독 참여자만)
  import { onMount } from 'svelte';
  import { get } from '../lib/api.js';
  import { go } from '../lib/router.svelte.js';
  import { memberState } from '../lib/game.js';

  let { id } = $props();
  let data = $state(null);
  let error = $state('');
  onMount(async () => {
    try { data = await get('/game/together', { g: id }); } catch (e) { error = e.message; }
  });
  const PILL = { done: 'ok', finish: 'ok', behind: 'late', wait: 'wait', rest: 'wait', before: 'wait' };
</script>

<p><a href="#/plans">‹ 통독표</a></p>
<h1>참여자 현황</h1>
{#if error}
  <p class="msg err">{error}</p>
{:else if !data}
  <p class="muted">불러오는 중…</p>
{:else if !data.group}
  <p class="muted">공동 통독에 참여하면 함께 읽는 사람들의 현황을 볼 수 있어요.</p>
{:else}
  {#if data.groups.length > 1}
    <div class="toolbar">
      <select value={data.group.id} onchange={(e) => go(`#/group/${e.target.value}`)} aria-label="공동 통독 고르기">
        {#each data.groups as g}<option value={g.id}>{g.name}</option>{/each}
      </select>
    </div>
  {/if}
  <p class="muted small">{data.group.name} · {data.members.length}명이 함께 읽고 있어요.</p>
  <ul class="card roster">
    {#each data.members as m (m.id)}
      <li>
        <span class="spread">
          <b>{m.name}{m.me ? ' (나)' : ''}</b>
          {#if m.state}<span class="pill {PILL[m.state]}">{memberState(m)}</span>{:else}<span class="muted small">비공개</span>{/if}
        </span>
        {#if m.state}
          <span class="bar"><i style="width:{m.percent}%"></i></span>
          <span class="muted small">진도 {m.percent}% · 연속 {m.streak}일</span>
        {/if}
      </li>
    {/each}
  </ul>
{/if}
