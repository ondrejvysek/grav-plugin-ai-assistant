(function () {
  // ---------- config ----------
  const DEBUG = !!(window.AiAssistDebug ?? (window.GravAdmin && GravAdmin.config && GravAdmin.config.ai_assist_debug));
  console.info('[AI Assistant] DEBUG =', DEBUG);

  // ---------- utils ----------
  function logTo(root, msg, obj) {
    if (!DEBUG) return;
    console.debug('[AI Assistant]', msg, obj || '');
    const pre = root.querySelector('.ai-debug-log');
    if (!pre) return;
    pre.style.display = '';
    pre.classList.remove('hidden');
    try {
      const t = new Date().toISOString().replace('T',' ').replace('Z','');
      pre.textContent += `[${t}] ${msg}${obj ? ' ' + JSON.stringify(obj, null, 2) : ''}\n`;
      pre.scrollTop = pre.scrollHeight;
    } catch (_) {}
  }
  function setStatus(root, txt) {
    const el = root.querySelector('.ai-actions-status');
    if (el) el.textContent = txt || '';
  }
  function ensureDebugPanel(root) {
    const wrapper = root.querySelector('.form-input-wrapper') || root;
    let box = root.querySelector('.ai-debug');
    if (DEBUG && !box) {
      box = document.createElement('div');
      box.className = 'ai-debug';
      box.style.marginTop = '8px';
      box.innerHTML = `
        <div class="ai-debug-head" style="font-weight:600;margin-bottom:4px;">AI Assistant Debug</div>
        <pre class="ai-debug-log" style="max-height:180px;overflow:auto;background:#111;color:#ddd;padding:8px;border-radius:6px;"></pre>
        <button type="button" data-ai="clear" class="button" style="margin-top:6px;">Clear</button>
      `;
      wrapper.appendChild(box);
    }
    if (box) {
      box.style.display = DEBUG ? '' : 'none';
      const pre = box.querySelector('.ai-debug-log');
      if (pre) {
        pre.style.display = DEBUG ? '' : 'none';
        if (pre.getAttribute('style') && /display\s*:\s*none/i.test(pre.getAttribute('style'))) {
          pre.setAttribute('style', pre.getAttribute('style').replace(/display\s*:\s*none;?/i, ''));
        }
      }
    }
  }

  // --- model & DOM helpers ---
  function setModelValue(dotPath, value) {
    try {
      const data = window.GravAdmin?.config?.objForm?.data;
      if (!data) return false;
      const keys = dotPath.split('.');
      let obj = data;
      while (keys.length > 1) {
        const k = keys.shift();
        if (typeof obj[k] !== 'object' || obj[k] === null) obj[k] = {};
        obj = obj[k];
      }
      obj[keys[0]] = value;
      return true;
    } catch (_) { return false; }
  }
  function setModelPrepend(dotPath, value) {
    try {
      const data = window.GravAdmin?.config?.objForm?.data;
      if (!data) return false;
      const keys = dotPath.split('.');
      let obj = data;
      while (keys.length > 1) {
        const k = keys.shift();
        if (typeof obj[k] !== 'object' || obj[k] === null) obj[k] = {};
        obj = obj[k];
      }
      const leaf = keys[0];
      obj[leaf] = String(value) + String(obj[leaf] || '');
      return true;
    } catch (_) { return false; }
  }
  
  
	function getCodeMirrorForTextarea(textarea) {
	  if (!textarea) return null;
	  // Typical Grav/CodeMirror structure: <textarea style="display:none"> + <div class="CodeMirror">
	  const next = textarea.nextElementSibling;
	  if (next && next.classList && next.classList.contains('CodeMirror') && next.CodeMirror) {
		return next.CodeMirror;
	  }
	  // Fallback: search nearby
	  const wrap = textarea.parentElement || document;
	  const cmDiv = wrap.querySelector('.CodeMirror');
	  if (cmDiv && cmDiv.CodeMirror) return cmDiv.CodeMirror;
	  return null;
	}
  
  
  
  
function setAllDom(names, value) {
  let count = 0;
  names.forEach((n) => {
    const nodes = document.querySelectorAll(`input[name="${n}"], textarea[name="${n}"]`);
    nodes.forEach((el) => {
      const isTextarea = el.tagName.toLowerCase() === 'textarea';
      if (isTextarea) {
        const cm = getCodeMirrorForTextarea(el);
        if (cm) {
          cm.setValue(String(value));
          cm.save(); // sync back to the hidden textarea
        } else {
          el.value = String(value);
        }
      } else {
        el.value = String(value);
      }
      el.dispatchEvent(new Event('input',  { bubbles: true }));
      el.dispatchEvent(new Event('change', { bubbles: true }));
      count++;
    });
  });
  return count;
}

function prependAll(names, value) {
  let count = 0;
  const prefix = String(value);
  names.forEach((n) => {
    const nodes = document.querySelectorAll(`textarea[name="${n}"], input[name="${n}"]`);
    nodes.forEach((el) => {
      const isTextarea = el.tagName.toLowerCase() === 'textarea';
      if (isTextarea) {
        const cm = getCodeMirrorForTextarea(el);
        if (cm) {
          const current = cm.getValue() || '';
          if (!current.startsWith(prefix)) {
            cm.setValue(prefix + current);
            cm.save();
            count++;
          }
        } else {
          const current = String(el.value || '');
          if (!current.startsWith(prefix)) {
            el.value = prefix + current;
            count++;
          }
        }
      } else {
        const current = String(el.value || '');
        if (!current.startsWith(prefix)) {
          el.value = prefix + current;
          count++;
        }
      }
      el.dispatchEvent(new Event('input',  { bubbles: true }));
      el.dispatchEvent(new Event('change', { bubbles: true }));
    });
  });
  return count;
}

  function reapplyLater(names, value, mode = 'set') {
    const fn = mode === 'prepend' ? (v)=>prependAll(names, v) : (v)=>setAllDom(names, v);
    requestAnimationFrame(() => fn(value));
    setTimeout(() => fn(value), 200);
    setTimeout(() => fn(value), 600);
  }

  // Field map (DOM names + model paths)
  const MAP = {
    description: {
      domNames: [
        'data[header][aura][description]',
        'data[header][description]'
      ],
      modelPaths: [
        'header.aura.description',
        'header.description'
      ]
    },
    keywords: {
      domNames: [
        'data[header][metadata][keywords]'
      ],
      modelPaths: [
        'header.metadata.keywords'
      ]
    },
    readingtime: {
      domNames: [
        'data[header][readingtime]',
        'data[readingtime]'
      ],
      modelPaths: [
        'header.readingtime',
        'readingtime'
      ]
    },
    content: {
      domNames: ['data[content]'],
      modelPaths: ['content']
    }
  };

  // ---------- server call ----------
  async function callPhp(root, type) {
    setStatus(root, 'Working…');

    const base  = (window.GravAdmin?.config?.base_url_relative) || '/admin';
    const nonce = (window.GravAdmin?.config?.admin_nonce) || '';

    // Prefer data-route on wrapper, fallback to current_url
    let route = root.getAttribute('data-route') || '';
    if (!route) {
      try {
        const cu = window.GravAdmin?.config?.current_url || '';
        const m = cu.match(/\/admin\/pages\/(.+)$/);
        if (m) route = m[1];
      } catch (_) {}
    }

    const url = `${base}/ai-assistant?type=${encodeURIComponent(type)}`
              + (route ? `&route=${encodeURIComponent(route)}` : '')
              + (nonce ? `&admin-nonce=${encodeURIComponent(nonce)}` : '');

    logTo(root, 'Request URL', { url, route });

    try {
      const resp = await fetch(url, {
        method: 'GET',
        headers: { 'X-Requested-With': 'XMLHttpRequest' }
      });

      let data;
      const ct = (resp.headers.get('content-type') || '').toLowerCase();
      if (ct.includes('application/json')) {
        data = await resp.json();
      } else {
        const txt = await resp.text();
        try { data = JSON.parse(txt); }
        catch { data = { error: 'Non-JSON response', status: resp.status, text_len: txt.length }; }
      }

      logTo(root, 'Response', { status: resp.status, data });

      if (resp.status !== 200) {
        console.error('AI Assistant: HTTP error', resp.status, data);
        setStatus(root, 'Failed');
        return;
      }
      if (data?.error) {
        console.error('AI Assistant: API error', data.error);
        setStatus(root, 'Failed');
        return;
      }

      // map server → model + ALL dom instances
      if (type === 'readingtime' && typeof data.readingtime !== 'undefined') {
        const value = String(data.readingtime);
        MAP.readingtime.modelPaths.forEach(p => setModelValue(p, value));
        const n = setAllDom(MAP.readingtime.domNames, value);
        reapplyLater(MAP.readingtime.domNames, value, 'set');
        logTo(root, 'Applied reading time', { count: n, names: MAP.readingtime.domNames });
      }

      if (type === 'description' && data.result) {
        const value = String(data.result || '').trim();
        MAP.description.modelPaths.forEach(p => setModelValue(p, value));
        const n = setAllDom(MAP.description.domNames, value);
        reapplyLater(MAP.description.domNames, value, 'set');
        logTo(root, 'Applied description', { count: n, names: MAP.description.domNames });
      }

      if (type === 'keywords' && (data.keywords || data.result)) {
        const value = String(data.keywords || data.result || '').trim();
        MAP.keywords.modelPaths.forEach(p => setModelValue(p, value));
        const n = setAllDom(MAP.keywords.domNames, value);
        reapplyLater(MAP.keywords.domNames, value, 'set');
        logTo(root, 'Applied keywords', { count: n, names: MAP.keywords.domNames });
      }

      if (type === 'lead' && data.lead) {
        const lead = String(data.lead || '').trim() + '\n\n';
        MAP.content.modelPaths.forEach(p => setModelPrepend(p, lead));
        const n = prependAll(MAP.content.domNames, lead);
        reapplyLater(MAP.content.domNames, lead, 'prepend');
        logTo(root, 'Prepended lead to content', { count: n, names: MAP.content.domNames });
      }

      setStatus(root, 'Finished');
      setTimeout(() => setStatus(root, ''), 1500);
    } catch (e) {
      console.error('AI Assistant: Fetch error', e);
      setStatus(root, 'Failed');
      logTo(root, 'Fetch error', { error: e?.message || String(e) });
    }
  }

  // ---------- binding ----------
  function bindOne(root) {
    if (!root || root.dataset.bound === '1') return;
    root.dataset.bound = '1';

    ensureDebugPanel(root);

    const snapshot = {
      descFound: !!document.querySelector(`input[name="${MAP.description.domNames[0]}"], textarea[name="${MAP.description.domNames[0]}"]`)
              || !!document.querySelector(`input[name="${MAP.description.domNames[1]}"], textarea[name="${MAP.description.domNames[1]}"]`),
      keywordsFound: !!document.querySelector(`input[name="${MAP.keywords.domNames[0]}"], textarea[name="${MAP.keywords.domNames[0]}"]`),
      timeFound: !!document.querySelector(`input[name="${MAP.readingtime.domNames[0]}"], textarea[name="${MAP.readingtime.domNames[0]}"]`)
              || !!document.querySelector(`input[name="${MAP.readingtime.domNames[1]}"], textarea[name="${MAP.readingtime.domNames[1]}"]`),
      contentFound: !!document.querySelector(`textarea[name="${MAP.content.domNames[0]}"]`),
      adminUrl: window.GravAdmin?.config?.current_url || null,
      debug: DEBUG
    };
    logTo(root, 'Init snapshot', snapshot);

    root.querySelectorAll('button[data-ai]').forEach((btn) => {
      btn.addEventListener('click', async () => {
        ensureDebugPanel(root); // in case it was injected later
        const action = btn.dataset.ai;
        logTo(root, 'Button clicked', { action });
        if (action === 'clear') {
          const pre = root.querySelector('.ai-debug-log');
          if (pre) pre.textContent = '';
          setStatus(root, '');
          return;
        }
        await callPhp(root, action);
      });
    });

    logTo(root, 'AI Assistant JS ready.');
  }

  function bindAll() {
    document.querySelectorAll('.ai-actions-field').forEach(bindOne);
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', bindAll);
  } else {
    bindAll();
  }

  // Watch for admin AJAX injections
  const obs = new MutationObserver((muts) => {
    muts.forEach((m) => {
      m.addedNodes.forEach((n) => {
        if (n.nodeType !== 1) return;
        if (n.matches?.('.ai-actions-field')) bindOne(n);
        n.querySelectorAll?.('.ai-actions-field').forEach(bindOne);
      });
    });
  });
  obs.observe(document.documentElement, { childList: true, subtree: true });
})();
