(() => {
  'use strict';

  /* ===== State ===== */
  let activeConvId = 0;
  let activeConvType = 'public';
  let lastMsgId = 0;
  let lastConvMsgId = {};
  let selectedFile = null;
  let renderedIds = new Set();
  let conversations = [];
  let friends = [];
  let selectedMembers = new Set();

  /* ===== DOM refs ===== */
  const msgInput     = document.getElementById('msgInput');
  const sendBtn      = document.getElementById('sendBtn');
  const msgCon       = document.getElementById('messagesContainer');
  const onlineSpan   = document.getElementById('onlineCount');
  const activeConvName = document.getElementById('activeConvName');
  const activeConvMeta = document.getElementById('activeConvMeta');
  const charCount    = document.getElementById('charCount');
  const menuToggle   = document.getElementById('menuToggle');
  const sidebar      = document.getElementById('sidebar');
  const emojiBtn     = document.getElementById('emojiBtn');
  const emojiPicker  = document.getElementById('emojiPicker');
  const emojiGrid    = document.getElementById('emojiGrid');
  const imageBtn     = document.getElementById('imageBtn');
  const fileInput    = document.getElementById('fileInput');
  const preview      = document.getElementById('imagePreview');
  const previewImg   = document.getElementById('previewImg');
  const previewClose = document.getElementById('previewClose');
  const convList     = document.getElementById('convList');
  const friendList   = document.getElementById('friendList');
  const groupList    = document.getElementById('groupList');
  const friendSection = document.getElementById('friendSection');
  const groupSection  = document.getElementById('groupSection');
  const searchInput  = document.getElementById('searchInput');
  const searchBtn    = document.getElementById('searchBtn');
  const msgTmpl      = document.getElementById('msgTemplate');
  const convTmpl     = document.getElementById('convItemTemplate');
  const onlineToggle = document.getElementById('onlineToggle');
  const onlineArrow  = document.getElementById('onlineArrow');
  const userList     = document.getElementById('userList');
  const onlineSection = document.getElementById('onlineSection');
  const friendReqBar  = document.getElementById('friendReqBar');
  const friendReqBadge = document.getElementById('friendReqBadge');

  // Modals
  const searchModal  = document.getElementById('searchModal');
  const searchResult = document.getElementById('searchResult');
  const searchClose  = document.getElementById('searchClose');
  const profileModal = document.getElementById('profileModal');
  const profileBody  = document.getElementById('profileBody');
  const profileClose = document.getElementById('profileClose');
  const profileTitle = document.getElementById('profileTitle');
  const myProfileModal = document.getElementById('myProfileModal');
  const myProfileBody  = document.getElementById('myProfileBody');
  const myProfileClose = document.getElementById('myProfileClose');
  const groupModal   = document.getElementById('groupModal');
  const groupClose   = document.getElementById('groupClose');
  const groupForm    = document.getElementById('groupForm');
  const groupName    = document.getElementById('groupName');
  const friendPicker = document.getElementById('friendPicker');
  const selectedCount = document.getElementById('selectedCount');
  const createGroupBtn = document.getElementById('createGroupBtn');
  const currentUserBtn = document.getElementById('currentUserBtn');
  const groupSettingsModal = document.getElementById('groupSettingsModal');
  const gsClose      = document.getElementById('gsClose');
  const gsBody       = document.getElementById('gsBody');
  const gsTitle      = document.getElementById('gsTitle');
  const friendReqModal = document.getElementById('friendReqModal');
  const friendReqBody  = document.getElementById('friendReqBody');
  const friendReqClose = document.getElementById('friendReqClose');

  /* ===== Emoji ===== */
  const emojis = ['😀','😃','😄','😁','😅','😂','🤣','😊','😇','🙂','😉','😌','😍','🥰','😘','😗','😙','😚','😋','😛','😜','🤪','😝','🤑','🤗','🤭','🤫','🤔','🤐','🤨','😐','😑','😶','😏','😒','🙄','😬','🤥','😌','😔','😪','🤤','😴','😷','🤒','🤕','🤢','🤮','🥳','🥺','😢','😭','😤','😠','😡','🤬','💀','☠️','💩','🤡','👍','👎','👊','✊','🤛','🤜','👏','🙌','👐','🤲','🤝','🙏','✌️','🤟','🤘','👌','💪','❤️','🧡','💛','💚','💙','💜','🖤','💔','💕','💞','💗','💖','💘','🎉','🎊','🎈','🔥','⭐','✨','💡','📌','🎯','🏆','👋','🤚','🖐️','✋','🖖','👌','🤏','✌️','🤞','🤟'];
  emojis.forEach(e => {
    const span = document.createElement('span');
    span.textContent = e; span.className = 'emoji-item';
    span.addEventListener('click', () => { msgInput.value += e; msgInput.dispatchEvent(new Event('input')); msgInput.focus(); emojiPicker.classList.remove('open'); });
    emojiGrid.appendChild(span);
  });
  emojiBtn.addEventListener('click', (e) => { e.stopPropagation(); emojiPicker.classList.toggle('open'); });
  document.addEventListener('click', (e) => { if (!emojiPicker.contains(e.target) && e.target !== emojiBtn) emojiPicker.classList.remove('open'); });

  /* ===== Image upload ===== */
  imageBtn.addEventListener('click', () => fileInput.click());
  fileInput.addEventListener('change', () => {
    const file = fileInput.files[0];
    if (!file) return;
    if (!['image/jpeg','image/png','image/gif','image/webp'].includes(file.type)) { alert('仅支持 JPG、PNG、GIF、WebP'); fileInput.value = ''; return; }
    if (file.size > 5*1024*1024) { alert('图片不能超过 5MB'); fileInput.value = ''; return; }
    selectedFile = file;
    const r = new FileReader();
    r.onload = (e) => { previewImg.src = e.target.result; preview.style.display = 'flex'; };
    r.readAsDataURL(file);
    checkSendable();
  });
  previewClose.addEventListener('click', clearImage);
  function clearImage() { selectedFile = null; if (fileInput) fileInput.value = ''; preview.style.display = 'none'; previewImg.src = ''; checkSendable(); }
  function checkSendable() { sendBtn.disabled = !(msgInput.value.trim().length > 0 || selectedFile !== null); }

  /* ===== Sidebar menu ===== */
  menuToggle?.addEventListener('click', () => sidebar.classList.toggle('open'));
  document.addEventListener('click', (e) => { if (sidebar.classList.contains('open') && !sidebar.contains(e.target) && e.target !== menuToggle) sidebar.classList.remove('open'); });

  /* ===== Online toggle ===== */
  onlineToggle?.addEventListener('click', () => {
    const list = document.getElementById('userList');
    if (list) {
      list.style.display = list.style.display === 'none' ? '' : 'none';
      onlineArrow.textContent = list.style.display === 'none' ? '▸' : '▾';
    }
  });

  /* ===== Header online toggle ===== */
  const headerOnlineToggle = document.getElementById('headerOnlineToggle');
  const headerOnlineList = document.getElementById('headerOnlineList');
  headerOnlineToggle?.addEventListener('click', (e) => {
    e.stopPropagation();
    if (headerOnlineList) {
      headerOnlineList.style.display = headerOnlineList.style.display === 'none' ? '' : 'none';
    }
  });
  document.addEventListener('click', (e) => {
    if (headerOnlineList && !headerOnlineList.contains(e.target) && e.target !== headerOnlineToggle) {
      headerOnlineList.style.display = 'none';
    }
  });

  /* ===== Textarea ===== */
  msgInput.addEventListener('input', () => {
    msgInput.style.height = 'auto'; msgInput.style.height = Math.min(msgInput.scrollHeight, 96) + 'px';
    charCount.textContent = msgInput.value.length; checkSendable();
  });

  /* ===== Search ===== */
  searchInput.addEventListener('keydown', (e) => { if (e.key === 'Enter') doSearch(searchInput.value.trim()); });
  searchBtn.addEventListener('click', () => doSearch(searchInput.value.trim()));

  function doSearch(q) {
    if (q.length < 1) return;
    fetch('api/search.php?q=' + encodeURIComponent(q))
      .then(r => r.json())
      .then(data => {
        if (data.error) {
          searchResult.innerHTML = `<div class="search-empty"><span class="search-empty-icon">🔍</span><p>${data.error}</p></div>`;
          searchModal.classList.remove('hidden');
          return;
        }
        let html = '';
        // Users
        if (data.users && data.users.length > 0) {
          html += '<div class="search-section"><div class="search-section-title">👤 用户</div>';
          data.users.forEach(u => {
            const name = u.nickname || u.username;
            const isMe = u.id === SESSION.userId;
            html += `
              <div class="search-user-card">
                <div class="search-card-avatar">${avatarHTML(name, u.avatar, u.avatar_color, 42)}</div>
                <div class="search-card-info">
                  <div class="search-card-name">${escHtml(name)}</div>
                  <div class="search-card-code">#${u.user_code}</div>
                  ${u.bio ? `<div class="search-card-bio">${escHtml(u.bio)}</div>` : ''}
                </div>
                ${isMe ? '<span class="search-card-self">自己</span>' : `<button class="search-add-btn" data-user='${JSON.stringify(u)}'>加好友</button>`}
              </div>
            `;
          });
          html += '</div>';
        }
        // Groups
        if (data.groups && data.groups.length > 0) {
          html += '<div class="search-section"><div class="search-section-title">💬 群聊</div>';
          data.groups.forEach(g => {
            html += `
              <div class="search-group-card" data-gid="${g.id}">
                <div class="search-card-avatar">${avatarHTML(g.name, g.avatar, '#6c5ce7', 42)}</div>
                <div class="search-card-info">
                  <div class="search-card-name">${escHtml(g.name)}</div>
                  <div class="search-card-code">${g.group_code}</div>
                  <div class="search-card-bio">${g.member_count} 位成员</div>
                </div>
                <span class="search-card-self">已加入</span>
              </div>
            `;
          });
          html += '</div>';
        }
        searchResult.innerHTML = html || '<div class="search-empty"><span class="search-empty-icon">🔍</span><p>未找到匹配的结果</p></div>';

        searchResult.querySelectorAll('[data-user]').forEach(btn => {
          btn.addEventListener('click', () => {
            const user = JSON.parse(btn.dataset.user);
            sendFriendRequest(user.user_code);
          });
        });
        searchResult.querySelectorAll('.search-group-card').forEach(card => {
          card.addEventListener('click', () => {
            const gid = parseInt(card.dataset.gid);
            switchConv(gid, 'group');
            searchModal.classList.add('hidden');
          });
        });
        searchModal.classList.remove('hidden');
      })
      .catch(() => {});
  }

  searchClose?.addEventListener('click', () => searchModal.classList.add('hidden'));

  /* ===== Friend requests ===== */
  function sendFriendRequest(code) {
    const fd = new FormData();
    fd.append('action', 'send');
    fd.append('code', code);
    fetch('api/friends.php', { method: 'POST', body: fd })
      .then(r => r.json())
      .then(data => {
        if (data.success) { alert('好友申请已发送！'); searchModal.classList.add('hidden'); }
        else { alert(data.error || '操作失败'); }
      });
  }

  function loadFriendRequests() {
    fetch('api/friends.php?action=pending')
      .then(r => r.json())
      .then(data => {
        const reqs = data.requests || [];
        if (reqs.length > 0) {
          friendReqBar.style.display = 'flex';
          friendReqBadge.textContent = reqs.length;
          friendReqBody.innerHTML = '';
          reqs.forEach(r => {
            const name = r.nickname || r.username;
            const div = document.createElement('div');
            div.className = 'request-item';
            div.innerHTML = `
              <div class="request-user">
                <span class="req-avatar">${avatarHTML(name, null, r.avatar_color, 28)}</span>
                <span>${escHtml(name)} <small>#${r.user_code}</small></span>
              </div>
              <div class="request-actions">
                <button class="req-btn approve" data-id="${r.id}">✓</button>
                <button class="req-btn reject" data-id="${r.id}">✗</button>
              </div>
            `;
            friendReqBody.appendChild(div);
            div.querySelector('.approve')?.addEventListener('click', () => handleFriendReq(r.id, 'approved'));
            div.querySelector('.reject')?.addEventListener('click', () => handleFriendReq(r.id, 'rejected'));
          });
        } else {
          friendReqBar.style.display = 'none';
          friendReqBody.innerHTML = '<p class="modal-empty">暂无好友请求</p>';
        }
      });
  }

  function handleFriendReq(id, status) {
    const fd = new FormData();
    fd.append('action', 'handle');
    fd.append('request_id', id);
    fd.append('status', status);
    fetch('api/friends.php', { method: 'POST', body: fd })
      .then(r => r.json())
      .then(data => {
        if (data.success) {
          loadFriendRequests();
          loadFriends();
          loadConversations();
        } else {
          alert(data.error || '操作失败');
        }
      })
      .catch(() => alert('网络错误'));
  }

  friendReqClose?.addEventListener('click', () => friendReqModal.classList.add('hidden'));

  /* ===== Close modals ===== */
  [searchModal, profileModal, myProfileModal, groupModal, groupSettingsModal, friendReqModal].forEach(m => {
    if (!m) return;
    m.addEventListener('click', (e) => { if (e.target === m) m.classList.add('hidden'); });
  });
  profileClose?.addEventListener('click', () => profileModal.classList.add('hidden'));
  myProfileClose?.addEventListener('click', () => myProfileModal.classList.add('hidden'));
  groupClose?.addEventListener('click', () => groupModal.classList.add('hidden'));
  gsClose?.addEventListener('click', () => groupSettingsModal.classList.add('hidden'));

  /* ===== Profile view ===== */
  function showUserProfile(user) {
    const isMe = user.id === SESSION.userId;
    const name = user.nickname || user.username;
    const isFriend = friends.some(f => f.user_code === user.user_code);
    profileTitle.textContent = name + ' 的资料';
    let html = `
      <div class="profile-card">
        <div class="profile-avatar-wrap">
          <div class="profile-avatar" style="overflow:hidden">${avatarHTML(name, user.avatar, user.avatar_color, 80)}</div>
        </div>
        <div class="profile-name">${escHtml(name)}</div>
        <div class="profile-code">#${user.user_code}</div>
        ${user.bio ? `<div class="profile-bio">${escHtml(user.bio)}</div>` : '<div class="profile-bio profile-bio-empty">暂无签名</div>'}
        <div class="profile-meta">
          <span>用户名: ${escHtml(user.username)}</span>
          <span>注册时间: ${user.created_at ? user.created_at.slice(0,10) : '未知'}</span>
        </div>
      </div>
    `;
    if (!isMe) {
      if (isFriend) {
        html += `<div style="display:flex;gap:8px;margin-top:12px">
          <button class="btn btn-primary profile-add-btn" id="chatFriendBtn" style="flex:1">发消息</button>
          <button class="btn profile-add-btn" id="removeFriendBtn" style="flex:1;background:var(--surface-2);color:var(--text);box-shadow:none">移除好友</button>
        </div>`;
      } else {
        html += `<button class="btn btn-primary profile-add-btn" id="addFriendBtn">+ 加好友</button>`;
      }
    }
    profileBody.innerHTML = html;
    profileModal.classList.remove('hidden');
    const addBtn = document.getElementById('addFriendBtn');
    if (addBtn) addBtn.addEventListener('click', () => { sendFriendRequest(user.user_code); profileModal.classList.add('hidden'); });
    const chatBtn = document.getElementById('chatFriendBtn');
    if (chatBtn) chatBtn.addEventListener('click', () => { profileModal.classList.add('hidden'); openPrivateChat(user.user_code); });
    const removeBtn = document.getElementById('removeFriendBtn');
    if (removeBtn) removeBtn.addEventListener('click', () => {
      if (!confirm('确定要删除好友 ' + escHtml(name) + ' 吗？')) return;
      const fd = new FormData();
      fd.append('action', 'remove');
      fd.append('code', user.user_code);
      fetch('api/friends.php', { method: 'POST', body: fd })
        .then(r => r.json())
        .then(data => {
          if (data.success) {
            profileModal.classList.add('hidden');
            loadFriends();
          } else alert(data.error || '操作失败');
        });
    });
  }
  profileClose?.addEventListener('click', () => profileModal.classList.add('hidden'));

  /* ===== My Profile ===== */
  const colors = ['#6c5ce7','#fd79a8','#00b894','#0984e3','#e17055','#00cec9','#a29bfe','#fdcb6e','#e84393','#55a3e8','#f8a5c2','#74b9ff'];
  currentUserBtn?.addEventListener('click', () => {
    document.getElementById('profUsername').value = SESSION.username;
    document.getElementById('profCode').value = SESSION.userCode;
    document.getElementById('profNickname').value = SESSION.nickname;
    fetch('api/profile.php?action=get&user_id=' + SESSION.userId).then(r=>r.json()).then(d => { if (d.user) document.getElementById('profBio').value = d.user.bio || ''; });
    const cp = document.getElementById('colorPicker'); cp.innerHTML = '';
    colors.forEach(c => {
      const div = document.createElement('div'); div.className = 'color-swatch' + (c === SESSION.avatarColor ? ' active' : '');
      div.style.background = c; div.dataset.color = c;
      div.addEventListener('click', () => { cp.querySelectorAll('.color-swatch').forEach(s=>s.classList.remove('active')); div.classList.add('active'); });
      cp.appendChild(div);
    });
    myProfileModal.classList.remove('hidden');
  });

  document.getElementById('profileForm')?.addEventListener('submit', (e) => {
    e.preventDefault();
    const nickname = document.getElementById('profNickname').value.trim();
    if (!nickname) { alert('昵称不能为空'); return; }
    const bio = document.getElementById('profBio').value.trim();
    const avatarFile = document.getElementById('avatarInput').files[0];
    const selectedColor = document.querySelector('#colorPicker .color-swatch.active');
    const fd = new FormData(); fd.append('nickname', nickname); fd.append('bio', bio);
    if (avatarFile) fd.append('avatar', avatarFile);
    fetch('api/profile.php?action=update', { method:'POST', body:fd })
      .then(r=>r.json()).then(data => {
        if (data.success) {
          SESSION.nickname = nickname;
          if (selectedColor) { const c = selectedColor.dataset.color; const fd2 = new FormData(); fd2.append('color', c); fetch('api/profile.php?action=color', { method:'POST', body:fd2 }); SESSION.avatarColor = c; }
          myProfileModal.classList.add('hidden');
          loadConversations();
          if (avatarFile) {
            fetch('api/profile.php?action=get&user_id=' + SESSION.userId).then(r=>r.json()).then(pd => { if (pd.user?.avatar) SESSION.userAvatar = pd.user.avatar; updateSidebarUser(); });
          } else {
            updateSidebarUser();
          }
        } else alert(data.error || '保存失败');
      });
  });

  function updateSidebarUser() {
    const el = document.querySelector('.current-user-name'); if (el) el.textContent = SESSION.nickname;
    const av = document.querySelector('.current-user .user-avatar-sm');
    if (av) {
      av.style.background = SESSION.avatarColor;
      av.innerHTML = avatarHTML(SESSION.nickname, SESSION.userAvatar, SESSION.avatarColor, 34);
    }
  }

  /* ===== Friends ===== */
  function loadFriends() {
    fetch('api/friends.php?action=list')
      .then(r => r.json())
      .then(data => {
        friends = data.friends || [];
        renderFriends();
      })
      .catch(() => {});
  }

  function renderFriends() {
    if (friends.length > 0) {
      friendSection.style.display = 'block';
      friendList.innerHTML = '';
      friends.forEach(f => renderFriendItem(f));
    } else {
      friendSection.style.display = 'none';
    }
  }

  function renderFriendItem(f) {
    const div = document.createElement('div');
    div.className = 'conv-item';
    const name = f.nickname || f.username;
    const conv = conversations.find(c => c.type === 'private' && c.other_user_code === f.user_code);
    div.dataset.id = f.user_code;
    div.dataset.type = 'private';
    let preview = '#' + f.user_code;
    if (conv && conv.last_msg) {
      preview = (conv.last_user === SESSION.nickname ? '你' : escHtml(conv.last_user)) + ': ' + (conv.last_msg.length > 25 ? conv.last_msg.slice(0,25) + '…' : conv.last_msg);
    }
    div.innerHTML = `
      <div class="conv-avatar">${avatarHTML(name, f.avatar, f.avatar_color, 36)}</div>
      <div class="conv-info">
        <div class="conv-name">${escHtml(name)}</div>
        <div class="conv-preview">${preview}</div>
      </div>
    `;
    div.addEventListener('click', (e) => {
      e.stopPropagation();
      fetch('api/profile.php?action=get&user_id=' + f.id)
        .then(r => r.json())
        .then(data => {
          if (data.user) showUserProfile(data.user);
        });
      if (window.innerWidth <= 768) sidebar.classList.remove('open');
    });
    if (activeConvType === 'private') {
      const activeConv = conversations.find(c => c.id == activeConvId && c.type === 'private');
      if (activeConv && activeConv.other_user_code === f.user_code) div.classList.add('active');
    }
    friendList.appendChild(div);
  }

  function openPrivateChat(code) {
    const fd = new FormData();
    fd.append('action', 'private');
    fd.append('code', code);
    fetch('api/create_conversation.php', { method: 'POST', body: fd })
      .then(r => r.json())
      .then(data => {
        if (data.conversation_id) {
          switchConv(data.conversation_id, 'private');
          loadConversations();
        } else alert(data.error || '无法私聊');
      });
  }

  /* ===== Groups ===== */
  createGroupBtn?.addEventListener('click', () => {
    // Load friends into picker
    fetch('api/friends.php?action=list')
      .then(r => r.json())
      .then(data => {
        const fs = data.friends || [];
        if (fs.length < 1) { alert('暂无好友，无法建群'); return; }
        selectedMembers.clear();
        updateSelectedCount();
        if (friendPicker) {
          friendPicker.innerHTML = '';
          fs.forEach(f => {
            const name = f.nickname || f.username;
            const label = document.createElement('label');
            label.className = 'friend-pick-item';
            label.innerHTML = `
              <input type="checkbox" data-id="${f.id}" data-name="${escHtml(name)}">
              <span class="pick-avatar" style="background:${f.avatar_color}">${name[0].toUpperCase()}</span>
              <span>${escHtml(name)}</span>
            `;
            label.querySelector('input').addEventListener('change', (e) => {
              if (e.target.checked) selectedMembers.add(f.id);
              else selectedMembers.delete(f.id);
              updateSelectedCount();
            });
            friendPicker.appendChild(label);
          });
        }
        groupModal.classList.remove('hidden');
      })
      .catch(() => {});
  });

  function updateSelectedCount() {
    if (selectedCount) selectedCount.textContent = '已选 ' + selectedMembers.size + ' 人（最少 1 人）';
  }

  groupForm?.addEventListener('submit', (e) => {
    e.preventDefault();
    const name = groupName.value.trim();
    if (!name) { alert('请输入群名称'); return; }
    if (selectedMembers.size < 1) { alert('请至少选择 1 位好友'); return; }

    const fd = new FormData();
    fd.append('action', 'group');
    fd.append('name', name);
    selectedMembers.forEach(id => fd.append('member_ids[]', id));

    fetch('api/create_conversation.php', { method: 'POST', body: fd })
      .then(r => r.json())
      .then(data => {
        if (data.conversation_id) {
          groupModal.classList.add('hidden'); groupName.value = '';
          alert('群聊创建成功！群号：' + data.group_code);
          switchConv(data.conversation_id, 'group');
          loadConversations();
        } else alert(data.error || '创建失败');
      });
  });

  /* ===== Conversation switching ===== */
  function switchConv(convId, type) {
    activeConvId = convId; activeConvType = type;
    document.querySelectorAll('.conv-item').forEach(el => el.classList.remove('active'));
    document.querySelectorAll('#friendList .conv-item').forEach(el => el.classList.remove('active'));

    if (convId === 0) {
      document.querySelector('.conv-item[data-id="0"][data-type="public"]')?.classList.add('active');
      activeConvName.textContent = '公共聊天';
      activeConvMeta.textContent = '所有人';
    } else {
      const conv = conversations.find(c => c.id == convId && c.type === type);
      if (type === 'private') {
        if (conv) {
          const friendItem = document.querySelector(`#friendList .conv-item[data-id="${conv.other_user_code}"]`);
          if (friendItem) friendItem.classList.add('active');
          activeConvName.textContent = conv.display_name || '私聊';
        } else {
          activeConvName.textContent = '私聊';
        }
        activeConvMeta.textContent = '';
      } else if (type === 'group') {
        const sel = document.querySelector(`.conv-item[data-id="${convId}"][data-type="group"]`);
        if (sel) sel.classList.add('active');
        if (conv) {
          activeConvName.textContent = conv.display_name || conv.name || '群聊';
          const code = conv.group_code ? ' #' + conv.group_code : '';
          activeConvMeta.textContent = `${conv.online_members || 0} 在线 / ${conv.member_count || 0} 位成员${code}`;
        } else {
          activeConvName.textContent = '群聊';
          activeConvMeta.textContent = '';
        }
      }
    }
    msgCon.innerHTML = '';
    renderedIds.clear();
    const key = type + '_' + convId;
    lastMsgId = 0;
    fetchMessages();
  }

  /* ===== Conversations ===== */
  function loadConversations() {
    fetch('api/conversations.php')
      .then(r => r.json())
      .then(data => {
        conversations = data.conversations || [];
        renderConversations();
      });
  }

  function renderConversations() {
    const groups = conversations.filter(c => c.type === 'group');
    groupSection.style.display = 'block';
    groupList.innerHTML = '';
    if (groups.length > 0) {
      groups.forEach(c => renderConvItem(groupList, c));
    } else {
      groupList.innerHTML = '<div style="padding:8px 12px;font-size:12px;color:var(--text-3)">暂无群聊，点击上方按钮创建</div>';
    }
  }

  function renderConvItem(container, conv) {
    const clone = convTmpl.content.cloneNode(true);
    const item = clone.querySelector('.conv-item');
    item.dataset.id = conv.id; item.dataset.type = conv.type;
    const avatar = clone.querySelector('.conv-avatar');
    avatar.innerHTML = avatarHTML(conv.display_name, conv.display_avatar, conv.display_color, 36);
    clone.querySelector('.conv-name').textContent = conv.display_name || '聊天';
    const preview = clone.querySelector('.conv-preview');
    if (conv.last_msg) {
      preview.textContent = conv.last_user + ': ' + (conv.last_msg.length > 30 ? conv.last_msg.slice(0,30) + '…' : conv.last_msg);
    } else {
      preview.textContent = conv.type === 'group' ? `${conv.member_count} 位成员` : '暂无消息';
    }
    if (conv.type === 'group') {
      item.addEventListener('contextmenu', (e) => { e.preventDefault(); showGroupSettings(conv); });
      const gear = document.createElement('span');
      gear.className = 'group-gear';
      gear.textContent = '⚙';
      gear.title = '群设置';
      gear.addEventListener('click', (e) => { e.stopPropagation(); showGroupSettings(conv); });
      item.appendChild(gear);
    }
    item.addEventListener('click', () => {
      switchConv(conv.id, conv.type);
      if (window.innerWidth <= 768) sidebar.classList.remove('open');
    });
    container.appendChild(clone);
    if (activeConvId == conv.id && activeConvType === conv.type) item.classList.add('active');
  }

  /* ===== Group settings ===== */
  function showGroupSettings(conv) {
    gsTitle.textContent = conv.display_name + ' 设置';
    gsBody.innerHTML = '<p class="modal-empty">加载中...</p>';
    groupSettingsModal.classList.remove('hidden');
    fetch('api/conversations.php')
      .then(r => r.json())
      .then(data => {
        const fc = (data.conversations || []).find(c => c.id == conv.id);
        if (fc) loadGroupSettings(conv.id, fc.role || 'member');
      });
  }

  function loadGroupSettings(convId, role) {
    let html = '';
    const isAdmin = role === 'owner' || role === 'admin';
    if (isAdmin) {
      html += `<form id="gsForm">
        <div class="form-group"><label>群名称</label><input type="text" id="gsName" maxlength="30"></div>
        <div class="form-group"><label>群头像</label><input type="file" id="gsAvatar" accept="image/jpeg,image/png,image/gif,image/webp"></div>
        <div class="form-group"><label class="checkbox-label"><input type="checkbox" id="gsAutoApprove" checked> 允许直接加入（无需审核）</label></div>
        <button type="submit" class="btn btn-primary" style="width:100%">保存设置</button>
      </form><hr style="margin:16px 0;border:none;border-top:1px solid var(--border)">`;
    }
    html += `<h4 style="font-size:14px;margin-bottom:8px;color:var(--text-2)">成员列表</h4><div id="gsMembers"></div>`;
    if (role === 'owner') {
      html += `<hr style="margin:16px 0;border:none;border-top:1px solid var(--border)">
        <button class="btn" id="dissolveGroupBtn" style="width:100%;background:#fff0f0;color:#e74c3c;border:1px solid #ffd5d5">解散群聊</button>`;
    }
    if (isAdmin) {
      html += `<hr style="margin:16px 0;border:none;border-top:1px solid var(--border)">
        <h4 style="font-size:14px;margin-bottom:8px;color:var(--text-2)">加入申请</h4><div id="gsRequests"></div>`;
    }
    gsBody.innerHTML = html;

    const conv = conversations.find(c => c.id == convId);
    const ni = document.getElementById('gsName');
    if (ni && conv) ni.value = conv.display_name || '';

    fetch('api/conversations.php').then(r=>r.json()).then(d => {
      const fc = (d.conversations || []).find(c => c.id == convId);
      const cb = document.getElementById('gsAutoApprove');
      if (cb && fc) cb.checked = fc.auto_approve != 0;
    });

    loadMembers(convId, role);
    if (isAdmin) loadRequests(convId);

    const dissolveBtn = document.getElementById('dissolveGroupBtn');
    if (dissolveBtn) {
      dissolveBtn.addEventListener('click', () => {
        if (!confirm('确定要解散此群聊吗？此操作不可撤销。')) return;
        const fd = new FormData();
        fd.append('action', 'dissolve');
        fd.append('conversation_id', convId);
        fetch('api/group_settings.php', { method: 'POST', body: fd })
          .then(r => r.json())
          .then(data => {
            if (data.success) {
              groupSettingsModal.classList.add('hidden');
              switchConv(0, 'public');
              loadConversations();
            } else alert(data.error || '操作失败');
          });
      });
    }

    const gf = document.getElementById('gsForm');
    if (gf) {
      gf.addEventListener('submit', (e) => {
        e.preventDefault();
        const fd = new FormData();
        fd.append('action', 'update'); fd.append('conversation_id', convId);
        const n = document.getElementById('gsName')?.value.trim();
        if (n) fd.append('name', n);
        const av = document.getElementById('gsAvatar')?.files[0];
        if (av) fd.append('avatar', av);
        const aa = document.getElementById('gsAutoApprove');
        fd.append('auto_approve', aa ? (aa.checked ? 1 : 0) : 1);
        fetch('api/group_settings.php', { method:'POST', body:fd })
          .then(r=>r.json()).then(d => { if (d.success) { alert('设置已保存'); loadConversations(); } else alert(d.error||'保存失败'); });
      });
    }
  }

  function loadMembers(convId, role) {
    const c = document.getElementById('gsMembers');
    if (!c) return;
    c.innerHTML = '<p class="modal-empty" style="font-size:13px">加载中...</p>';
    // Get members via the conversation data
    fetch('api/conversations.php').then(r=>r.json()).then(d => {
      // Simplified: show members from the conversation list
      c.innerHTML = '<p class="modal-empty" style="font-size:13px">使用群管理管理成员</p>';
    });
  }

  function loadRequests(convId) {
    const c = document.getElementById('gsRequests');
    if (!c) return;
    fetch('api/join_requests.php?conversation_id=' + convId)
      .then(r=>r.json()).then(data => {
        const reqs = data.requests || [];
        if (reqs.length === 0) { c.innerHTML = '<p class="modal-empty" style="font-size:13px">暂无待审核申请</p>'; return; }
        c.innerHTML = '';
        reqs.forEach(r => {
          const name = r.nickname || r.username;
          const div = document.createElement('div'); div.className = 'request-item';
          div.innerHTML = `
            <div class="request-user"><span class="req-avatar" style="background:${r.avatar_color}">${name[0].toUpperCase()}</span><span>${escHtml(name)} <small>#${r.user_code}</small></span></div>
            <div class="request-actions"><button class="req-btn approve" data-id="${r.id}">✓</button><button class="req-btn reject" data-id="${r.id}">✗</button></div>`;
          c.appendChild(div);
          div.querySelector('.approve')?.addEventListener('click', () => handleRequest(r.id, 'approved', convId));
          div.querySelector('.reject')?.addEventListener('click', () => handleRequest(r.id, 'rejected', convId));
        });
      });
  }

  function handleRequest(requestId, status, convId) {
    const fd = new FormData(); fd.append('request_id', requestId); fd.append('status', status);
    fetch('api/join_requests.php?conversation_id=' + convId, { method:'POST', body:fd })
      .then(r=>r.json()).then(data => { if (data.success) { loadRequests(convId); loadConversations(); } else alert(data.error||'操作失败'); });
  }

  /* ===== Send ===== */
  function sendMessage() {
    const text = msgInput.value.trim();
    if (!text && !selectedFile) return;
    if (text.length > 500) return;
    sendBtn.disabled = true;
    const fd = new FormData();
    if (text) fd.append('message', text);
    if (selectedFile) fd.append('image', selectedFile);
    fd.append('conversation_id', activeConvId);
    const ep = activeConvId === 0 ? 'api/send.php' : 'api/conversation_send.php';
    fetch(ep, { method:'POST', body:fd })
      .then(r=>r.json()).then(data => {
        if (data.success) { msgInput.value = ''; msgInput.style.height = 'auto'; charCount.textContent = '0'; clearImage(); fetchMessages(); }
        else alert(data.error || '发送失败');
      })
      .catch(() => {})
      .finally(() => setTimeout(() => checkSendable(), 300));
  }
  sendBtn.addEventListener('click', sendMessage);
  msgInput.addEventListener('keydown', (e) => { if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); sendMessage(); } });

  /* ===== Fetch messages ===== */
  let fetchSeq = 0;
  function fetchMessages() {
    const seq = ++fetchSeq;
    const myId = activeConvId;
    const myType = activeConvType;
    const ep = myId === 0
      ? 'api/messages.php?since=' + lastMsgId
      : 'api/conversation_messages.php?conversation_id=' + myId + '&since=' + lastMsgId;
    fetch(ep)
      .then(r => r.json())
      .then(data => {
        if (seq !== fetchSeq || myId !== activeConvId || myType !== activeConvType) return;
        const msgs = data.messages || [];
        msgs.forEach(m => {
          if (!renderedIds.has(m.id)) { renderMessage(m); renderedIds.add(m.id); }
          if (m.id > lastMsgId) lastMsgId = m.id;
        });
        const key = myType + '_' + myId;
        lastConvMsgId[key] = lastMsgId;
        if (myId === 0 && data.online_count !== undefined) updateOnline(data.online_count);
      })
      .catch(() => {});
  }

  /* ===== Fetch users ===== */
  function fetchUsers() {
    fetch('api/users.php')
      .then(r => r.json())
      .then(data => {
        renderUserList(data.users || []);
        if (activeConvId === 0) updateOnline(data.online_count);
      });
  }

  function renderUserList(users) {
    if (!userList) return;
    userList.innerHTML = '';
    users.forEach(u => {
      const dName = u.display_name || u.nickname || u.username;
      const div = document.createElement('div'); div.className = 'user-item';
      div.innerHTML = `<div class="user-avatar-sm" style="overflow:hidden">${avatarHTML(dName, u.avatar, u.avatar_color, 34)}</div>
        <div class="user-item-info"><div class="user-item-name">${escHtml(dName)}</div><div class="user-item-status">● 在线</div></div>`;
      div.addEventListener('click', () => {
        fetch('api/profile.php?action=get&user_id=' + u.id)
          .then(r => r.json())
          .then(data => {
            if (data.user) showUserProfile(data.user);
          });
      });
      userList.appendChild(div);
    });
    // Also update header online list
    renderHeaderOnlineList(users);
  }

  function renderHeaderOnlineList(users) {
    const container = document.getElementById('headerOnlineList');
    if (!container) return;
    container.innerHTML = '';
    users.forEach(u => {
      const dName = u.display_name || u.nickname || u.username;
      const div = document.createElement('div'); div.className = 'header-online-item';
      div.innerHTML = `<span class="hop-avatar">${avatarHTML(dName, u.avatar, u.avatar_color, 30)}</span><span class="hop-name">${escHtml(dName)}</span>`;
      div.addEventListener('click', () => {
        fetch('api/profile.php?action=get&user_id=' + u.id)
          .then(r => r.json())
          .then(data => {
            if (data.user) showUserProfile(data.user);
            container.style.display = 'none';
          });
      });
      container.appendChild(div);
    });
  }

  /* ===== Render message ===== */
  function renderMessage(m) {
    const clone = msgTmpl.content.cloneNode(true);
    const msg = clone.querySelector('.msg');
    msg.classList.toggle('own', m.is_own);
    const avatar = clone.querySelector('.msg-avatar');
    avatar.style.cursor = 'pointer';
    avatar.innerHTML = avatarHTML(m.username, m.user_avatar, m.avatar_color, 34);
    avatar.addEventListener('click', () => {
      fetch('api/profile.php?action=get&user_id=' + m.user_id)
        .then(r => r.json())
        .then(data => {
          if (data.user) showUserProfile(data.user);
        });
    });
    const nameEl = clone.querySelector('.msg-name');
    nameEl.style.cursor = 'pointer';
    nameEl.addEventListener('click', () => {
      fetch('api/profile.php?action=get&user_id=' + m.user_id)
        .then(r => r.json())
        .then(data => {
          if (data.user) showUserProfile(data.user);
        });
    });
    clone.querySelector('.msg-time').textContent = formatTime(m.created_at);
    const textEl = clone.querySelector('.msg-text');
    const imgEl = clone.querySelector('.msg-image');
    if (m.message) { textEl.textContent = m.message; } else { textEl.style.display = 'none'; }
    if (m.image) {
      const img = document.createElement('img'); img.src = m.image; img.alt = '图片'; img.className = 'msg-img';
      img.addEventListener('click', () => window.open(m.image, '_blank')); imgEl.appendChild(img);
    } else { imgEl.style.display = 'none'; }
    msgCon.appendChild(clone);
    scrollToBottom();
  }

  function updateOnline(count) {
    if (count !== undefined) {
      onlineSpan.textContent = count;
      const headerCount = document.getElementById('headerOnlineCount');
      if (headerCount) headerCount.textContent = count;
      if (activeConvId === 0) {
        activeConvMeta.textContent = count + ' 人在线';
      }
    }
  }

  /* ===== Helpers ===== */
  function formatTime(dt) { if (!dt) return ''; const d = new Date(dt.replace(' ','T')); return d.getHours().toString().padStart(2,'0')+':'+d.getMinutes().toString().padStart(2,'0'); }
  function escHtml(str) { const el = document.createElement('span'); el.textContent = str; return el.innerHTML; }
  function scrollToBottom() { msgCon.scrollTop = msgCon.scrollHeight; }
  function avatarHTML(name, url, color, size) {
    const s = size || 36; const c = color || '#6c5ce7'; const letter = (name ? name[0] : '?').toUpperCase();
    if (url) {
      return `<img src="${url}" style="width:${s}px;height:${s}px;object-fit:cover;border-radius:50%;display:block">`;
    }
    return `<div style="width:${s}px;height:${s}px;border-radius:50%;background:${c};display:flex;align-items:center;justify-content:center;color:#fff;font-size:${Math.round(s*0.45)}px;font-weight:600;font-family:Inter,sans-serif;overflow:hidden">${escHtml(letter)}</div>`;
  }

  /* ===== Init ===== */
  const loading = msgCon.querySelector('.loading-msg');
  if (loading) loading.remove();

  document.querySelector('.conv-item[data-id="0"]')?.classList.add('active');
  document.querySelector('.conv-item[data-id="0"]')?.addEventListener('click', () => {
    switchConv(0, 'public');
    if (window.innerWidth <= 768) sidebar.classList.remove('open');
  });

  loadConversations();
  loadFriends();
  loadFriendRequests();
  fetchMessages();
  fetchUsers();
  updateSidebarUser();

  setInterval(fetchMessages, 1500);
  setInterval(fetchUsers, 5000);
  setInterval(loadConversations, 10000);
  setInterval(loadFriends, 10000);
  setInterval(loadFriendRequests, 15000);
})();
