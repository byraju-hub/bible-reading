<script>
  import { onMount } from 'svelte';
  import { get } from '../../lib/api.js';
  import { shortDate } from '../../lib/dates.js';

  let data = $state(null);
  let error = $state('');
  onMount(async () => {
    try { data = await get('/admin/stats'); } catch (e) { error = e.message; }
  });
  const max = $derived(Math.max(1, ...Object.values(data?.daily ?? {}).map((d) => d.chapters)));
</script>

{#if error}
  <p class="msg err">{error}</p>
{:else if !data}
  <p class="muted">불러오는 중…</p>
{:else}
  <div class="kpis">
    <div class="card kpi"><span>회원</span><b>{data.members}명</b></div>
    <a class="card kpi" href="#/admin/users"><span>승인 대기</span><b>{data.pending}명</b></a>
    <div class="card kpi"><span>오늘 읽은 사람</span><b>{data.today_readers}명</b></div>
    <div class="card kpi"><span>최근 7일 읽은 장</span><b>{data.week_chapters.toLocaleString()}</b></div>
  </div>
  <section class="card tbl-wrap">
    <table class="tbl">
      <thead><tr><th>날짜</th><th class="num">읽은 사람</th><th class="num">읽은 장</th><th></th></tr></thead>
      <tbody>
        {#each Object.entries(data.daily) as [d, v]}
          <tr><td>{shortDate(d)}</td><td class="num">{v.users}</td><td class="num">{v.chapters}</td>
            <td><span class="bar"><i style="width:{(v.chapters / max) * 100}%"></i></span></td></tr>
        {/each}
      </tbody>
    </table>
  </section>
  <section class="card tbl-wrap">
    <table class="tbl">
      <thead><tr><th>진행 중인 통독표</th><th class="num">인원</th></tr></thead>
      <tbody>
        {#each data.plans as p}<tr><td>{p.name}</td><td class="num">{p.n}</td></tr>
        {:else}<tr><td colspan="2" class="muted">아직 없습니다.</td></tr>{/each}
      </tbody>
    </table>
  </section>
{/if}
