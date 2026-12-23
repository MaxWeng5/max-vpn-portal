<script setup>
import { computed, onMounted, onUnmounted, reactive, ref } from 'vue'
import QRCode from 'qrcode'
import { api, jsonBody, userApi } from './api'

const path = ref(window.location.pathname)
const busy = ref(false)
const error = ref('')
const notice = ref('')
const captchaVersion = ref(Date.now())
const login = reactive({ email: '', password: '' })
const registration = reactive({ email: '', password: '', captcha: '' })
const adminLogin = reactive({ username: '', password: '', otp: '' })
const planDraft = reactive({ name: '朋友月套餐', gb: 50 })
const selectedPlans = reactive({})
const me = ref(null)
const nodes = ref([])
const qr = ref('')
const admin = ref(null)
const users = ref([])
const plans = ref([])
const budget = ref(null)

const isAdmin = computed(() => path.value.startsWith('/admin'))
const subscriptionUrl = computed(() => me.value?.token
  ? `${window.location.origin}/api/sub/${encodeURIComponent(me.value.token)}` : '')
const pendingUsers = computed(() => users.value.filter((user) => user.approval_status !== 'approved'))
const activeUsers = computed(() => users.value.filter((user) => user.approval_status === 'approved'))

function navigate(next) {
  window.history.pushState({}, '', next)
  path.value = next
  error.value = ''
  notice.value = ''
  if (next === '/dashboard') loadDashboard()
  if (next === '/admin') loadAdmin()
}

function onPopState() {
  path.value = window.location.pathname
  if (path.value === '/dashboard') loadDashboard()
  if (path.value === '/admin') loadAdmin()
}

function formatBytes(bytes) {
  const value = Number(bytes || 0)
  if (value >= 1_000_000_000) return `${(value / 1_000_000_000).toFixed(1)} GB`
  return `${(value / 1_000_000).toFixed(1)} MB`
}

function formatDate(value) {
  return value ? new Intl.DateTimeFormat('zh-CN', { dateStyle: 'medium' }).format(new Date(value)) : '未设置'
}

function refreshCaptcha() {
  captchaVersion.value = Date.now()
}

async function run(action) {
  if (busy.value) return
  busy.value = true
  error.value = ''
  notice.value = ''
  try {
    await action()
  } catch (cause) {
    error.value = cause.message || '操作失败'
  } finally {
    busy.value = false
  }
}

function submitLogin() {
  run(async () => {
    const data = await api('/api/login-email', { method: 'POST', body: jsonBody(login) })
    sessionStorage.setItem('maxvpn_user_token', data.access_token)
    navigate('/dashboard')
  })
}

function submitRegistration() {
  run(async () => {
    const data = await api('/api/register', { method: 'POST', body: jsonBody(registration) })
    if (data?.pending) {
      navigate('/pending')
    }
  }).finally(refreshCaptcha)
}

function submitAdminLogin() {
  run(async () => {
    await api('/admin-api/login', { method: 'POST', body: jsonBody(adminLogin) })
    navigate('/admin')
  })
}

async function loadDashboard() {
  if (!sessionStorage.getItem('maxvpn_user_token')) {
    navigate('/login')
    return
  }
  try {
    const [profile, nodeList] = await Promise.all([userApi('/api/me'), userApi('/api/nodes')])
    me.value = profile
    nodes.value = nodeList || []
  } catch (cause) {
    sessionStorage.removeItem('maxvpn_user_token')
    navigate('/login')
    error.value = cause.message
  }
}

async function showQr() {
  if (!subscriptionUrl.value) return
  try {
    qr.value = await QRCode.toDataURL(subscriptionUrl.value, { width: 280, margin: 2 })
  } catch {
    error.value = '二维码生成失败，请复制订阅链接'
  }
}

function copySubscription() {
  run(async () => {
    await navigator.clipboard.writeText(subscriptionUrl.value)
    notice.value = '订阅链接已复制'
  })
}

function userLogout() {
  sessionStorage.removeItem('maxvpn_user_token')
  me.value = null
  qr.value = ''
  navigate('/login')
}

async function loadAdmin() {
  try {
    const [settings, userList, planList, usage] = await Promise.all([
      api('/admin-api/settings'), api('/admin-api/users'),
      api('/admin-api/plans'), api('/admin-api/friend-budget'),
    ])
    admin.value = settings
    users.value = userList || []
    plans.value = planList || []
    budget.value = usage
    for (const user of users.value) {
      if (!selectedPlans[user.id] && plans.value.length) selectedPlans[user.id] = plans.value[0].id
    }
  } catch (cause) {
    admin.value = null
    navigate('/admin/login')
    error.value = cause.message
  }
}

function approve(user) {
  run(async () => {
    if (!selectedPlans[user.id]) throw new Error('请先创建并选择套餐')
    const result = await api(`/admin-api/users/${user.id}/approve`, {
      method: 'POST', body: jsonBody({ plan_id: Number(selectedPlans[user.id]) }),
    })
    await loadAdmin()
    notice.value = result.provisioned ? `${user.email} 已开通` : `${user.email} 审核通过，节点配置待确认`
  })
}

function retryProvision(user) {
  run(async () => {
    const result = await api(`/admin-api/users/${user.id}/provision`, { method: 'POST' })
    await loadAdmin()
    notice.value = result.provisioned ? `${user.email} 节点配置已确认` : '节点仍未确认，请检查朋友服务节点'
  })
}

function reject(user) {
  run(async () => {
    await api(`/admin-api/users/${user.id}/reject`, { method: 'POST' })
    await loadAdmin()
    notice.value = `${user.email} 已拒绝`
  })
}

function addPlan() {
  run(async () => {
    const bytes = Math.round(Number(planDraft.gb) * 1_000_000_000)
    if (!Number.isSafeInteger(bytes) || bytes <= 0) throw new Error('请输入有效的 GB 数量')
    await api('/admin-api/plans', {
      method: 'POST', body: jsonBody({ name: planDraft.name, type: 'total', total_traffic: bytes, price: 0 }),
    })
    await loadAdmin()
    notice.value = '套餐已创建'
  })
}

function adminLogout() {
  run(async () => {
    await api('/admin-api/logout', { method: 'POST' })
    admin.value = null
    navigate('/admin/login')
  })
}

onMounted(() => {
  window.addEventListener('popstate', onPopState)
  if (path.value === '/' || path.value === '/index.html') navigate('/login')
  else if (path.value === '/dashboard') loadDashboard()
  else if (path.value === '/admin') loadAdmin()
})
onUnmounted(() => window.removeEventListener('popstate', onPopState))
</script>

<template>
  <div class="shell">
    <header class="topbar">
      <button class="brand" type="button" @click="navigate(isAdmin ? '/admin' : '/login')">
        <span class="brand-icon">M</span><span>MAX <em>VPN</em></span>
      </button>
      <div class="top-links">
        <span class="eyebrow">PRIVATE NETWORK</span>
        <button v-if="me" class="text-button" type="button" @click="userLogout">退出登录</button>
        <button v-else-if="admin" class="text-button" type="button" @click="adminLogout">管理员退出</button>
        <button v-else-if="!isAdmin" class="text-button" type="button" @click="navigate('/admin/login')">管理入口</button>
      </div>
    </header>

    <main>
      <div v-if="error" class="message error" role="alert">{{ error }}</div>
      <div v-if="notice" class="message success" role="status">{{ notice }}</div>

      <section v-if="path === '/login'" class="auth-layout">
        <div class="hero-copy">
          <div class="kicker"><span class="pulse"></span> INVITATION ONLY</div>
          <h1>连接世界，<br><span>掌握自己的节奏。</span></h1>
          <p>你的私人网络空间。登录后获取专属订阅，查看节点和流量状态。</p>
          <div class="hero-rule"><span>01</span><span>私人账号 · 专属配置 · 自主管理</span></div>
        </div>
        <div class="card auth-card">
          <div class="card-overline">MEMBER ACCESS</div>
          <h2>欢迎回来</h2>
          <p class="muted">使用已开通的邮箱账号登录。</p>
          <form @submit.prevent="submitLogin">
            <label>邮箱地址<input v-model.trim="login.email" type="email" autocomplete="email" required placeholder="you@example.com"></label>
            <label>密码<input v-model="login.password" type="password" autocomplete="current-password" required placeholder="输入密码"></label>
            <button class="primary" type="submit" :disabled="busy">{{ busy ? '请稍候…' : '登录账号' }} <span>↗</span></button>
          </form>
          <p class="small-note">还没有账号？<button class="inline-button" type="button" @click="navigate('/register')">申请注册</button></p>
        </div>
      </section>

      <section v-else-if="path === '/register'" class="auth-layout">
        <div class="hero-copy">
          <div class="kicker"><span class="pulse"></span> REQUEST ACCESS</div>
          <h1>一个账号，<br><span>一条专属连接。</span></h1>
          <p>注册后由管理员审核开通。审核前不会创建节点配置。</p>
        </div>
        <div class="card auth-card">
          <div class="card-overline">NEW MEMBER</div>
          <h2>申请账号</h2>
          <form @submit.prevent="submitRegistration">
            <label>邮箱地址<input v-model.trim="registration.email" type="email" autocomplete="email" required placeholder="you@example.com"></label>
            <label>设置密码<input v-model="registration.password" type="password" autocomplete="new-password" minlength="6" required placeholder="至少 6 位"></label>
            <label>图形验证码</label>
            <div class="captcha-row"><input v-model.trim="registration.captcha" required maxlength="4" placeholder="输入图中字符"><button type="button" class="captcha" @click="refreshCaptcha"><img :src="`/api/captcha?v=${captchaVersion}`" alt="点击刷新验证码"></button></div>
            <button class="primary" type="submit" :disabled="busy">{{ busy ? '请稍候…' : '提交申请' }} <span>↗</span></button>
          </form>
          <p class="small-note"><button class="inline-button" type="button" @click="navigate('/login')">返回登录</button></p>
        </div>
      </section>

      <section v-else-if="path === '/pending'" class="center-card card">
        <div class="status-icon">✓</div><div class="card-overline">REQUEST RECEIVED</div>
        <h2>申请已提交</h2><p class="muted">管理员审核并分配套餐后，就可以登录获取订阅。</p>
        <button class="secondary" type="button" @click="navigate('/login')">返回登录</button>
      </section>

      <section v-else-if="path === '/dashboard'" class="dashboard">
        <div class="page-heading"><div><div class="kicker">YOUR CONNECTION</div><h1>我的私人网络</h1><p>{{ me?.email }}</p></div><span class="pill" :class="me?.service_paused_by_budget || !me?.provisioned ? 'warning' : ''">{{ me?.service_paused_by_budget ? '本期额度已用完' : (me?.provisioned ? '已开通' : '节点待确认') }}</span></div>
        <div class="grid-two">
          <div class="card feature-card"><div class="card-overline">YOUR NODE</div><h2>{{ nodes[0]?.name || '等待节点上线' }}</h2><p class="muted">{{ nodes[0] ? `${nodes[0].host} · ${nodes[0].latency ?? '—'} ms` : '节点状态会在这里显示' }}</p><div class="divider"></div><div class="stats"><div><span>已用流量</span><strong>{{ formatBytes(me?.traffic_used) }}</strong></div><div><span>套餐额度</span><strong>{{ formatBytes(me?.traffic_limit) }}</strong></div><div><span>到期时间</span><strong>{{ formatDate(me?.expired_at) }}</strong></div></div></div>
          <div class="card connection-card"><div class="card-overline">SHADOWROCKET</div><h2>获取你的订阅</h2><p class="muted">在 Shadowrocket 中添加订阅链接。二维码包含你的专属密钥，请勿公开分享。</p><div class="actions"><button class="primary" type="button" :disabled="!subscriptionUrl || !me?.provisioned || me?.service_paused_by_budget" @click="copySubscription">复制订阅链接</button><button class="secondary" type="button" :disabled="!subscriptionUrl || !me?.provisioned || me?.service_paused_by_budget" @click="showQr">显示二维码</button></div><img v-if="qr" class="qr" :src="qr" alt="专属订阅链接二维码"><p v-if="!me?.provisioned" class="small-note">管理员已审核，节点配置还在确认中，请稍后刷新。</p><p v-if="me?.service_paused_by_budget" class="small-note">朋友服务本期总流量已用完，待新账期恢复。</p></div>
        </div>
        <p class="footnote">连接信息仅对已审核账号展示。流量按服务端定期同步，可能有短暂延迟。</p>
      </section>

      <section v-else-if="path === '/admin/login'" class="auth-layout">
        <div class="hero-copy"><div class="kicker">CONTROL ROOM</div><h1>每一条连接，<br><span>都清楚可见。</span></h1><p>审核账号、分配套餐，查看朋友服务的使用情况。</p></div>
        <div class="card auth-card"><div class="card-overline">ADMIN ACCESS</div><h2>管理员登录</h2><form @submit.prevent="submitAdminLogin"><label>用户名<input v-model.trim="adminLogin.username" required autocomplete="username"></label><label>密码<input v-model="adminLogin.password" type="password" required autocomplete="current-password"></label><label>双重验证码（如已开启）<input v-model.trim="adminLogin.otp" inputmode="numeric" maxlength="6" autocomplete="one-time-code"></label><button class="primary" type="submit" :disabled="busy">{{ busy ? '请稍候…' : '进入管理台' }} <span>↗</span></button></form></div>
      </section>

      <section v-else-if="path === '/admin'" class="dashboard">
        <div class="page-heading"><div><div class="kicker">CONTROL ROOM</div><h1>朋友服务管理台</h1><p>你好，{{ admin?.username || '管理员' }}</p></div><button class="secondary" type="button" @click="loadAdmin">刷新数据</button></div>
        <div class="metric-row"><div class="card metric"><span>本期总额度</span><strong>{{ formatBytes(budget?.limit_bytes) }}</strong></div><div class="card metric"><span>朋友已使用</span><strong>{{ formatBytes(budget?.used_bytes) }}</strong></div><div class="card metric"><span>待审核</span><strong>{{ pendingUsers.filter(u => u.approval_status === 'pending').length }}</strong></div><div class="card metric"><span>停用待确认</span><strong>{{ budget?.unconfirmed_pauses ?? 0 }}</strong></div></div>
        <div v-if="budget?.exhausted" class="message error">本期朋友总额度已用完。系统正在暂停朋友节点。</div>
        <div class="grid-two admin-grid"><div class="card"><div class="card-overline">APPLICATIONS</div><h2>账号申请</h2><p v-if="!pendingUsers.length" class="muted">暂无待处理申请。</p><div v-for="user in pendingUsers" :key="user.id" class="user-row"><div><strong>{{ user.email }}</strong><small>{{ user.approval_status === 'pending' ? '等待审核' : '已拒绝' }} · {{ formatDate(user.created_at) }}</small></div><template v-if="user.approval_status === 'pending'"><select v-model="selectedPlans[user.id]" aria-label="选择套餐"><option v-for="plan in plans" :key="plan.id" :value="plan.id">{{ plan.name }}</option></select><button class="mini-primary" type="button" :disabled="busy || !plans.length" @click="approve(user)">开通</button><button class="mini-secondary" type="button" :disabled="busy" @click="reject(user)">拒绝</button></template></div></div>
          <div class="card"><div class="card-overline">PLAN SETUP</div><h2>创建朋友套餐</h2><p class="muted">先创建额度，再为通过审核的账号分配。</p><form class="plan-form" @submit.prevent="addPlan"><label>套餐名称<input v-model.trim="planDraft.name" required></label><label>每人总流量（GB）<input v-model.number="planDraft.gb" type="number" min="1" step="1" required></label><button class="primary" type="submit" :disabled="busy">创建套餐 <span>↗</span></button></form></div></div>
        <div class="card member-card"><div class="card-overline">MEMBERS</div><h2>已审核账号</h2><p v-if="!activeUsers.length" class="muted">还没有已审核账号。</p><div v-for="user in activeUsers" :key="user.id" class="member-row"><div><strong>{{ user.email }}</strong><small>{{ user.plan_name || '未分配套餐' }}</small></div><span>{{ formatBytes(user.traffic_used) }} / {{ formatBytes(user.traffic_limit) }}</span><span class="pill" :class="!user.enabled || !user.provisioned ? 'warning' : ''">{{ !user.enabled ? '停用' : (user.provisioned ? '可用' : '节点待确认') }}</span><button v-if="!user.provisioned" class="mini-primary" type="button" :disabled="busy" @click="retryProvision(user)">重试开通</button></div></div>
      </section>

      <section v-else class="center-card card"><h2>页面不存在</h2><button class="secondary" type="button" @click="navigate('/login')">返回首页</button></section>
    </main>

    <footer><span>MAX VPN · PRIVATE ACCESS</span><span>仅供受邀账号使用</span></footer>
  </div>
</template>
