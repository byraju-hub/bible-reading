<script>
  import { get } from '../../lib/api.js';
  import { app } from '../../lib/state.svelte.js';
  import { saveCsv } from '../../lib/csv.js';

  let from = $state(`${app.today.slice(0, 8)}01`);
  let to = $state(app.today);
  let group = $state(0);
  let sort = $state('earned');
  let data = $state(null);
  let error = $state('');
  let latest = 0;

  $effect(() => {
    const query = { from, to, group };
    if (!query.from || !query.to) return;
    const mine = ++latest;
    get('/admin/awards', query)
      .then((r) => { if (mine === latest) { data = r; error = ''; } })
      .catch((e) => { if (mine === latest) error = e.message; });
  });
  const list = $derived([...(data?.rows ?? [])].sort((a, b) => b[sort] - a[sort] || b.earned - a.earned || a.name.localeCompare(b.name, 'ko')));
  const download = () => saveCsv(`시상현황_${data.from}_${data.to}.csv`, [
    ['이름', '소속', '읽어서 모음', '선물함', '받음', '가장 긴 연속(일)', '읽은 날'],
    ...list.map((m) => [m.name, m.affiliation, m.earned, m.sent, m.received, m.streak, m.days]),
  ]);
</script>

<section class="card pad">
  <div class="range">
    <label class="inp">시작<input type="date" bind:value={from} /></label>
    <label class="inp">끝<input type="date" bind:value={to} /></label>
  </div>
  <label class="inp">대상
    <select bind:value={group}>
      <option value={0}>전체 회원</option>
      {#each data?.groups ?? [] as g}<option value={g.id}>{g.name}</option>{/each}
    </select>
  </label>
</section>
{#if error}
  <p class="msg err">{error}</p>
{:else if !data}
  <p class="muted">불러오는 중…</p>
{:else}
  <div class="toolbar">
    <select bind:value={sort} aria-label="정렬">
      <option value="earned">읽어서 모은 수</option><option value="sent">선물한 수</option><option value="streak">가장 긴 연속</option>
    </select>
    <button class="btn ghost" onclick={download}>엑셀용 CSV 받기</button>
  </div>
  <section class="card tbl-wrap">
    <table class="tbl">
      <thead><tr><th></th><th>이름</th><th class="num">모음</th><th class="num">보냄</th><th class="num">받음</th><th class="num">연속</th><th class="num">읽은 날</th></tr></thead>
      <tbody>
        {#each list as m, i (m.id)}
          <tr><td>{i + 1}</td><td>{m.name}</td><td class="num"><b>{m.earned}</b></td><td class="num">{m.sent}</td><td class="num">{m.received}</td><td class="num">{m.streak}</td><td class="num">{m.days}</td></tr>
        {:else}
          <tr><td colspan="7" class="muted">해당하는 회원이 없습니다.</td></tr>
        {/each}
      </tbody>
    </table>
  </section>
  <p class="muted small">시상 기준인 “모음”은 선물해도 줄지 않습니다. 읽음을 취소해 회수된 열매는 빠집니다. 처음부터 다시 읽기를 하면 지난 읽음 기록도 읽은 날에 포함됩니다.</p>
{/if}
