    /* =========================================================================
       COSTANTI & STATO GLOBALE
       ========================================================================= */
    const STORAGE_KEY = "chrome_todo_hub_v1";
    const THEME_KEY = "chrome_todo_hub_theme_v1";

    const COLOR_PALETTE = [
      { name: "Indaco", hex: "#6366f1" },
      { name: "Smeraldo", hex: "#10b981" },
      { name: "Ambra", hex: "#f59e0b" },
      { name: "Corallo", hex: "#ef4444" },
      { name: "Ciano", hex: "#06b6d4" },
      { name: "Fucsia", hex: "#ec4899" },
      { name: "Viola", hex: "#8b5cf6" },
      { name: "Lime", hex: "#84cc16" },
      { name: "Arancio", hex: "#f97316" },
      { name: "Ardesia", hex: "#64748b" }
    ];

    const EMOJI_PRESETS = ["📌", "💼", "🏠", "🚀", "🛒", "📚", "🎯", "💡", "🛠️", "❤️"];

    let state = null;
    let fileHandle = null; // File System Access API handle (quando collegato)

    let uiState = {
      activeListId: null,
      archiveView: false,
      searchQuery: "",
      statusFilter: "all", // 'all' | 'active' | 'completed'
      priorityFilter: "all", // 'all' | 'low' | 'medium' | 'high'
      selectedTagFilters: [],
      draftTaskTags: [],
      draftNotesOpen: false,
      dueFilter: null,          // null | 'soon'
      filtersOpen: false,
      draftTagsOpen: false,
      expandedNotes: new Set(),
      groupBy: "priority",      // 'priority' | 'tag' | 'none'
      collapsedGroups: { done: true },
      smartView: null,          // null | 'today'
      selectMode: false,
      selectedTaskIds: new Set(),
      visibleTaskIds: [],
      activeReminders: [],
      calYear: null,
      calMonth: null,
      calDay: null
    };

    const UI_KEY = "chrome_todo_hub_ui_v1";
    try {
      const savedUi = JSON.parse(localStorage.getItem(UI_KEY) || "{}");
      if (["priority", "tag", "none"].includes(savedUi.groupBy)) uiState.groupBy = savedUi.groupBy;
      if (savedUi.collapsedGroups && typeof savedUi.collapsedGroups === "object") uiState.collapsedGroups = savedUi.collapsedGroups;
    } catch (e) {}
    function persistUi() {
      try {
        localStorage.setItem(UI_KEY, JSON.stringify({ groupBy: uiState.groupBy, collapsedGroups: uiState.collapsedGroups }));
      } catch (e) {}
    }

    /* =========================================================================
       DATI INIZIALI DI ESEMPIO
       ========================================================================= */
    function createDemoData() {
      const now = new Date().toISOString();
      const todayStr = new Date().toISOString().slice(0, 10);

      return {
        version: 1,
        updatedAt: now,
        lastFileSavedAt: null,
        lastFileName: null,
        tags: [
          { id: "tag-urgent", name: "Urgente", color: "#ef4444" },
          { id: "tag-work", name: "Lavoro", color: "#6366f1" },
          { id: "tag-home", name: "Casa", color: "#10b981" },
          { id: "tag-idea", name: "Idea", color: "#f59e0b" },
          { id: "tag-chrome", name: "Setup", color: "#06b6d4" }
        ],
        lists: [
          {
            id: "list-daily",
            name: "Oggi & Priorità",
            description: "Obiettivi principali della giornata e promemoria veloci.",
            emoji: "🚀",
            color: "#6366f1",
            archived: false,
            createdAt: now
          },
          {
            id: "list-work",
            name: "Progetti & Lavoro",
            description: "Attività operative, revisioni e pianificazione.",
            emoji: "💼",
            color: "#06b6d4",
            archived: false,
            createdAt: now
          },
          {
            id: "list-home",
            name: "Casa & Spesa",
            description: "Commissioni quotidiane e acquisti domestici.",
            emoji: "🏠",
            color: "#10b981",
            archived: false,
            createdAt: now
          },
          {
            id: "list-archived-demo",
            name: "Sprint Q1 (Archiviata)",
            description: "Esempio di lista archiviata ripristinabile con un clic.",
            emoji: "📚",
            color: "#8b5cf6",
            archived: true,
            createdAt: now
          }
        ],
        tasks: [
          {
            id: "t-1",
            listId: "list-daily",
            title: "Impostare questa pagina come Nuova Scheda / Home in Chrome",
            notes: "Usa un'estensione tipo 'Custom New Tab URL' oppure imposta file:///... nelle impostazioni di avvio.",
            priority: "high",
            dueDate: todayStr,
            tagIds: ["tag-chrome", "tag-urgent"],
            completed: false,
            archived: false,
            createdAt: now
          },
          {
            id: "t-2",
            listId: "list-daily",
            title: "Collegare un file JSON locale con 'Salva su File'",
            notes: "Così avrai una copia fisica del file nella cartella del PC oltre al salvataggio automatico nel browser.",
            priority: "medium",
            dueDate: "",
            tagIds: ["tag-work"],
            completed: false,
            archived: false,
            createdAt: now
          },
          {
            id: "t-3",
            listId: "list-daily",
            title: "Controllare email e messaggi del mattino",
            notes: "",
            priority: "low",
            dueDate: "",
            tagIds: ["tag-work"],
            completed: true,
            archived: false,
            createdAt: now
          },
          {
            id: "t-4",
            listId: "list-work",
            title: "Bozze architettura nuovi moduli locali",
            notes: "",
            priority: "high",
            dueDate: "",
            tagIds: ["tag-work", "tag-idea"],
            completed: false,
            archived: false,
            createdAt: now
          },
          {
            id: "t-5",
            listId: "list-home",
            title: "Caffè in grani, olio extravergine e frutta fresca",
            notes: "",
            priority: "medium",
            dueDate: "",
            tagIds: ["tag-home"],
            completed: false,
            archived: false,
            createdAt: now
          },
          {
            id: "t-6",
            listId: "list-daily",
            title: "Task di esempio già archiviato",
            notes: "Puoi ripristinarlo dalla sezione Archivio in basso a sinistra.",
            priority: "low",
            dueDate: "",
            tagIds: ["tag-idea"],
            completed: true,
            archived: true,
            createdAt: now
          }
        ]
      };
    }

    /* =========================================================================
       UTILITÀ
       ========================================================================= */
    function uid(prefix = "id") {
      return `${prefix}-${Date.now().toString(36)}-${Math.random().toString(36).slice(2, 7)}`;
    }

    function escapeHtml(str) {
      if (str === null || str === undefined) return "";
      return String(str)
        .replace(/&/g, "&amp;")
        .replace(/</g, "&lt;")
        .replace(/>/g, "&gt;")
        .replace(/"/g, "&quot;")
        .replace(/'/g, "&#039;");
    }

    function showToast(message, icon = "✨", action = null) {
      const container = document.getElementById("toastContainer");
      const el = document.createElement("div");
      el.className = "toast";
      el.innerHTML = `<span aria-hidden="true">${escapeHtml(icon)}</span><span>${escapeHtml(message)}</span>`;
      if (action) {
        const btn = document.createElement("button");
        btn.type = "button";
        btn.className = "toast-action";
        btn.textContent = action.label;
        btn.addEventListener("click", () => {
          action.onClick();
          el.remove();
        });
        el.appendChild(btn);
      }
      container.appendChild(el);
      setTimeout(() => {
        el.style.opacity = "0";
        el.style.transform = "translateY(6px)";
        el.style.transition = "all 180ms ease";
        setTimeout(() => el.remove(), 190);
      }, action ? 6000 : 2800);
    }

    function hexToRgba(hex, alpha = 0.16) {
      const clean = (hex || "#6366f1").replace("#", "");
      if (clean.length !== 6) return `rgba(99, 102, 241, ${alpha})`;
      const r = parseInt(clean.slice(0, 2), 16);
      const g = parseInt(clean.slice(2, 4), 16);
      const b = parseInt(clean.slice(4, 6), 16);
      return `rgba(${r}, ${g}, ${b}, ${alpha})`;
    }

    function formatItalianDateTime(isoStr) {
      if (!isoStr) return "";
      const d = new Date(isoStr);
      if (Number.isNaN(d.getTime())) return "";
      return d.toLocaleString("it-IT", {
        day: "2-digit",
        month: "2-digit",
        hour: "2-digit",
        minute: "2-digit"
      });
    }

    function getDueStatus(dueDateStr, completed) {
      if (!dueDateStr || completed) return null;
      const today = new Date();
      today.setHours(0, 0, 0, 0);
      const [y, m, d] = dueDateStr.split("-").map(Number);
      if (!y || !m || !d) return null;
      const due = new Date(y, m - 1, d);
      due.setHours(0, 0, 0, 0);

      const diffDays = Math.round((due - today) / 86400000);
      const formatted = due.toLocaleDateString("it-IT", { day: "2-digit", month: "short" });

      if (diffDays < 0) return { label: `Scaduto (${formatted})`, cls: "overdue" };
      if (diffDays === 0) return { label: `Oggi (${formatted})`, cls: "today" };
      if (diffDays === 1) return { label: `Domani (${formatted})`, cls: "" };
      return { label: formatted, cls: "" };
    }

    /* =========================================================================
       PERSISTENZA LOCALE (LOCALSTORAGE + FILE JSON)
       ========================================================================= */
    /* =========================================================================
       PERSISTENZA LOCALE, ANNULLA E SALVATAGGIO AUTOMATICO SU FILE
       ========================================================================= */
    const UNDO_LIMIT = 50;
    let lastSnapshot = null;
    const undoStack = [];
    let fileSaveTimer = null;
    let fileAutosaveWarned = false;

    function persistLocal(showIndicatorMsg = null) {
      try {
        state.updatedAt = new Date().toISOString();
        const json = JSON.stringify(state);
        if (lastSnapshot !== null) {
          undoStack.push(lastSnapshot);
          if (undoStack.length > UNDO_LIMIT) undoStack.shift();
        }
        localStorage.setItem(STORAGE_KEY, json);
        scheduleServerPush(json);
        lastSnapshot = json;
        updateSaveStatusUI(showIndicatorMsg);
        scheduleFileAutosave();
      } catch (err) {
        console.error("Errore salvataggio localStorage:", err);
        showToast("Attenzione: spazio localStorage pieno o non disponibile", "⚠️");
      }
    }

    function saveSilently() {
      try {
        const json = JSON.stringify(state);
        localStorage.setItem(STORAGE_KEY, json);
        scheduleServerPush(json);
        lastSnapshot = json;
      } catch (err) {
        console.error("Errore salvataggio localStorage:", err);
      }
    }

    function undoLastChange() {
      const prev = undoStack.pop();
      if (!prev) {
        showToast("Niente da annullare", "ℹ️");
        return;
      }
      state = JSON.parse(prev);
      lastSnapshot = prev;
      localStorage.setItem(STORAGE_KEY, prev);
      scheduleFileAutosave();
      renderAll();
      showToast("Modifica annullata", "↩️");
    }

    function undoAction() {
      return { label: "Annulla", onClick: undoLastChange };
    }

    function scheduleFileAutosave() {
      if (!fileHandle) return;
      clearTimeout(fileSaveTimer);
      fileSaveTimer = setTimeout(writeFileNow, 1500);
    }

    async function writeFileNow() {
      if (!fileHandle) return;
      try {
        const writable = await fileHandle.createWritable();
        await writable.write(JSON.stringify(state, null, 2));
        await writable.close();
        state.lastFileSavedAt = new Date().toISOString();
        saveSilently();
        updateSaveStatusUI();
        fileAutosaveWarned = false;
      } catch (err) {
        console.warn("Salvataggio automatico su file non riuscito:", err);
        if (!fileAutosaveWarned) showToast('Salvataggio automatico su file non riuscito: usa "Salva su file"', "⚠️");
        fileAutosaveWarned = true;
      }
    }

    // Sync con il server (api/todo.php): vince la copia più recente, e le modifiche vanno al server.
    let serverPushTimer = null;
    let serverPending = null;
    const csrfToken = () => document.querySelector('meta[name="csrf"]')?.content || "";
    function scheduleServerPush(json) {
      serverPending = json;
      clearTimeout(serverPushTimer);
      serverPushTimer = setTimeout(pushToServer, 1200);
    }
    async function pushToServer() {
      const body = serverPending;
      if (!body) return;
      serverPending = null;
      try {
        const res = await fetch("api/todo.php", { method: "PUT", headers: { "Content-Type": "application/json", "X-CSRF": csrfToken() }, body });
        if (!res.ok) throw new Error(String(res.status));
      } catch (e) {
        serverPending = body; // riprovo alla prossima modifica
      }
    }
    async function syncFromServer() {
      try {
        const res = await fetch("api/todo.php", { headers: { "X-CSRF": csrfToken() } });
        if (!res.ok) return;
        const { data } = await res.json();
        const localRaw = localStorage.getItem(STORAGE_KEY);
        let local = null;
        try { local = localRaw ? JSON.parse(localRaw) : null; } catch (e) { local = null; }
        const serverTime = data?.updatedAt ? Date.parse(data.updatedAt) : 0;
        const localTime = local?.updatedAt ? Date.parse(local.updatedAt) : 0;
        if (data && serverTime > localTime) {
          localStorage.setItem(STORAGE_KEY, JSON.stringify(data));
        } else if (local && localTime > serverTime) {
          scheduleServerPush(localRaw);
        }
      } catch (e) {
        // offline o server non raggiungibile: uso la copia del browser
      }
    }

    function loadInitialState() {
      try {
        const raw = localStorage.getItem(STORAGE_KEY);
        if (!raw) {
          state = createDemoData();
          persistLocal();
          return;
        }
        const parsed = JSON.parse(raw);
        if (!parsed || !Array.isArray(parsed.lists) || !Array.isArray(parsed.tasks)) {
          state = createDemoData();
          persistLocal();
          return;
        }
        state = normalizeData(parsed);
      } catch (err) {
        console.error("Errore lettura dati salvati:", err);
        state = createDemoData();
      }
    }

    function updateSaveStatusUI(customMsg = null) {
      const localLabel = document.getElementById("localSaveLabel");
      const fileMeta = document.getElementById("fileSyncMeta");

      const updatedFmt = formatItalianDateTime(state.updatedAt);
      localLabel.textContent = customMsg
        ? customMsg
        : `Salvato in locale${updatedFmt ? " • " + updatedFmt : ""}`;

      if (state.lastFileName || fileHandle) {
        const fname = (fileHandle && fileHandle.name) || state.lastFileName || "todo-hub.json";
        const ftime = state.lastFileSavedAt ? ` • salvato ${formatItalianDateTime(state.lastFileSavedAt)}` : "";
        fileMeta.textContent = `File disco: ${fname}${ftime}`;
      } else {
        fileMeta.textContent = `File disco: non collegato (usa "Salva su File" per sincronizzare un .json)`;
      }
    }

    async function saveToDiskFile() {
      const jsonStr = JSON.stringify(state, null, 2);

      // Tentativo 1: File System Access API (Chrome / Edge su Desktop)
      if (typeof window.showSaveFilePicker === "function") {
        try {
          if (!fileHandle) {
            fileHandle = await window.showSaveFilePicker({
              suggestedName: state.lastFileName || "todo-hub-dati.json",
              types: [
                {
                  description: "File JSON Todo Hub",
                  accept: { "application/json": [".json"] }
                }
              ]
            });
          }
          const writable = await fileHandle.createWritable();
          await writable.write(jsonStr);
          await writable.close();

          state.lastFileName = fileHandle.name;
          state.lastFileSavedAt = new Date().toISOString();
          persistLocal("Salvato su file disco");
          showToast(`Salvato in "${fileHandle.name}"`, "💾");
          return;
        } catch (err) {
          if (err && err.name === "AbortError") {
            showToast("Salvataggio su file annullato", "ℹ️");
            return;
          }
          console.warn("showSaveFilePicker non riuscito, uso download fallback:", err);
          fileHandle = null;
        }
      }

      // Fallback universale: download file .json
      downloadJsonFile("todo-hub-dati.json");
      state.lastFileName = "todo-hub-dati.json";
      state.lastFileSavedAt = new Date().toISOString();
      persistLocal("Scaricato file JSON");
    }

    async function openFromDiskFile() {
      if (typeof window.showOpenFilePicker === "function") {
        try {
          const [handle] = await window.showOpenFilePicker({
            multiple: false,
            types: [
              {
                description: "File JSON Todo Hub",
                accept: { "application/json": [".json"] }
              }
            ]
          });
          const file = await handle.getFile();
          const text = await file.text();
          applyImportedJson(text, file.name, handle);
          return;
        } catch (err) {
          if (err && err.name === "AbortError") return;
          console.warn("showOpenFilePicker non riuscito, uso input file:", err);
        }
      }
      document.getElementById("fallbackFileInput").value = "";
      document.getElementById("fallbackFileInput").click();
    }

    function downloadJsonFile(filename) {
      const blob = new Blob([JSON.stringify(state, null, 2)], { type: "application/json" });
      const url = URL.createObjectURL(blob);
      const a = document.createElement("a");
      a.href = url;
      a.download = filename;
      document.body.appendChild(a);
      a.click();
      a.remove();
      setTimeout(() => URL.revokeObjectURL(url), 1000);
      showToast(`Esportato "${filename}"`, "⬇️");
    }

    function applyImportedJson(rawText, filename = "importato.json", handle = null) {
      try {
        const parsed = JSON.parse(rawText);
        if (!parsed || !Array.isArray(parsed.lists) || !Array.isArray(parsed.tasks)) {
          showToast("Formato JSON non valido per Todo Hub", "❌");
          return;
        }

        const next = normalizeData(parsed);
        const skipped = parsed.tasks.length - next.tasks.length + (parsed.lists.length - next.lists.length);
        const now = new Date().toISOString();

        state = {
          ...next,
          updatedAt: now,
          lastFileSavedAt: handle ? now : next.lastFileSavedAt,
          lastFileName: handle ? handle.name : filename
        };

        fileHandle = handle || null;
        uiState.activeListId = null;
        uiState.selectedTagFilters = [];
        uiState.draftTaskTags = [];
        uiState.selectedTaskIds = new Set();
        uiState.smartView = null;
        persistLocal("Dati caricati da file");
        renderAll();
        if (skipped > 0) {
          showToast(`Caricato "${filename}" · ${skipped} elementi non validi ignorati`, "⚠️", undoAction());
        } else {
          showToast(`Caricato "${filename}"`, "📂", undoAction());
        }
      } catch (err) {
        console.error("Errore parsing JSON:", err);
        showToast("Impossibile leggere il file JSON selezionato", "❌");
      }
    }

    /* =========================================================================
       TEMA & OROLOGIO
       ========================================================================= */
    function initTheme() {
      const saved = localStorage.getItem(THEME_KEY);
      const prefersDark = window.matchMedia && window.matchMedia("(prefers-color-scheme: dark)").matches;
      const theme = saved === "light" || saved === "dark" ? saved : prefersDark ? "dark" : "light";
      applyTheme(theme);
    }

    function applyTheme(theme) {
      document.documentElement.setAttribute("data-theme", theme);
      localStorage.setItem(THEME_KEY, theme);
      document.getElementById("themeIcon").innerHTML = `<svg class="ic" aria-hidden="true"><use href="#i-${theme === "dark" ? "sun" : "moon"}"></use></svg>`;
    }

    function startClock() {
      const timeEl = document.getElementById("clockTime");
      const dateEl = document.getElementById("clockDate");

      const tick = () => {
        const now = new Date();
        timeEl.textContent = now.toLocaleTimeString("it-IT", {
          hour: "2-digit",
          minute: "2-digit"
        });
        dateEl.textContent = now.toLocaleDateString("it-IT", {
          weekday: "long",
          day: "numeric",
          month: "long"
        });
      };

      tick();
      setInterval(tick, 15000);
    }

    /* =========================================================================
       OPERAZIONI SU LISTE & TASK
       ========================================================================= */
    function ensureActiveListId() {
      const activeLists = state.lists.filter((l) => !l.archived);
      if (activeLists.length === 0) {
        uiState.activeListId = null;
        return null;
      }
      const exists = activeLists.some((l) => l.id === uiState.activeListId);
      if (!exists) {
        uiState.activeListId = activeLists[0].id;
      }
      return uiState.activeListId;
    }

    function getActiveList() {
      const id = ensureActiveListId();
      if (!id) return null;
      return state.lists.find((l) => l.id === id) || null;
    }

    function getTagById(tagId) {
      return state.tags.find((t) => t.id === tagId) || null;
    }

    function moveList(listId, direction) {
      const idx = state.lists.findIndex((l) => l.id === listId);
      if (idx === -1) return;
      const targetIdx = idx + direction;
      if (targetIdx < 0 || targetIdx >= state.lists.length) return;

      const copy = [...state.lists];
      const [item] = copy.splice(idx, 1);
      copy.splice(targetIdx, 0, item);
      state.lists = copy;
      persistLocal();
      renderSidebarLists();
    }

    function archiveList(listId) {
      const list = state.lists.find((l) => l.id === listId);
      if (!list) return;
      list.archived = true;
      ensureActiveListId();
      persistLocal();
      renderAll();
      showToast(`Lista "${list.name}" archiviata`, "📦", undoAction());
    }

    function restoreList(listId) {
      const list = state.lists.find((l) => l.id === listId);
      if (!list) return;
      list.archived = false;
      uiState.activeListId = list.id;
      uiState.archiveView = false;
      persistLocal();
      renderAll();
      showToast(`Lista "${list.name}" ripristinata`, "♻️");
    }

    function deleteListPermanently(listId) {
      const list = state.lists.find((l) => l.id === listId);
      if (!list) return;
      state.lists = state.lists.filter((l) => l.id !== listId);
      state.tasks = state.tasks.filter((t) => t.listId !== listId);
      ensureActiveListId();
      persistLocal();
      renderAll();
      showToast(`Lista "${list.name}" eliminata`, "🗑️", undoAction());
    }

    function toggleTaskCompleted(taskId) {
      const task = state.tasks.find((t) => t.id === taskId);
      if (!task) return;
      if (!task.completed && task.recurrence && task.recurrence !== "none" && task.dueDate) {
        const today = todayIso();
        do {
          task.dueDate = shiftIsoDate(task.dueDate, task.recurrence);
        } while (task.dueDate < today);
        if (task.remindAt) {
          const now = localIsoDateTime();
          do {
            task.remindAt = shiftIsoDateTime(task.remindAt, task.recurrence);
          } while (task.remindAt <= now);
        }
        task.notifiedFor = "";
        persistLocal();
        renderAll();
        showToast(`Prossima occorrenza: ${formatShortDate(task.dueDate)}`, "🔁", undoAction());
        return;
      }
      task.completed = !task.completed;
      task.completedAt = task.completed ? new Date().toISOString() : "";
      persistLocal();
      renderAll();
    }

    function archiveTask(taskId) {
      const task = state.tasks.find((t) => t.id === taskId);
      if (!task) return;
      task.archived = true;
      uiState.selectedTaskIds.delete(taskId);
      persistLocal();
      renderAll();
      showToast("Task spostato in Archivio", "📦", undoAction());
    }

    function restoreTask(taskId) {
      const task = state.tasks.find((t) => t.id === taskId);
      if (!task) return;
      const parentList = state.lists.find((l) => l.id === task.listId);
      if (parentList && parentList.archived) {
        parentList.archived = false;
      }
      task.archived = false;
      persistLocal();
      renderAll();
      showToast("Task ripristinato", "♻️", undoAction());
    }

    function deleteTaskWithUndo(taskId) {
      state.tasks = state.tasks.filter((t) => t.id !== taskId);
      uiState.selectedTaskIds.delete(taskId);
      uiState.activeReminders = uiState.activeReminders.filter((id) => id !== taskId);
      persistLocal();
      renderAll();
      showToast("Task eliminato", "🗑️", undoAction());
    }

    function archiveCompletedInCurrentList() {
      const list = getActiveList();
      if (!list) return;
      let count = 0;
      state.tasks.forEach((t) => {
        if (t.listId === list.id && !t.archived && t.completed) {
          t.archived = true;
          count++;
        }
      });
      if (count === 0) {
        showToast("Nessun task completato da archiviare in questa lista", "ℹ️");
        return;
      }
      persistLocal();
      renderBoard();
      renderArchive();
      renderSidebarLists();
      showToast(`${count} task completati archiviati`, "🧹", undoAction());
    }

    /* =========================================================================
       RENDERING UI
       ========================================================================= */
    function renderAll() {
      ensureActiveListId();
      updateSaveStatusUI();
      renderSidebarLists();
      renderSmartViews();
      renderTagSelectors();
      checkReminders();

      const archivePanel = document.getElementById("archivePanel");
      const activeBoardView = document.getElementById("activeBoardView");

      if (uiState.archiveView) {
        archivePanel.style.display = "flex";
        activeBoardView.style.display = "none";
        renderArchive();
      } else {
        archivePanel.style.display = "none";
        activeBoardView.style.display = "flex";
        renderBoard();
      }

      const archivedTasksCount = state.tasks.filter((t) => t.archived).length;
      const archivedListsCount = state.lists.filter((l) => l.archived).length;
      document.getElementById("archiveCountBadge").textContent = archivedTasksCount + archivedListsCount;
    }

    function renderSidebarLists() {
      const container = document.getElementById("activeListsContainer");
      const activeLists = state.lists.filter((l) => !l.archived);

      if (activeLists.length === 0) {
        container.innerHTML = `<div style="padding:10px; font-size:0.82rem; color:var(--text-muted);">Nessuna lista attiva. Crea la tua prima lista con ＋.</div>`;
        return;
      }

      container.innerHTML = activeLists
        .map((list) => {
          const isSelected = !uiState.archiveView && !uiState.smartView && list.id === uiState.activeListId;
          const openCount = state.tasks.filter(
            (t) => t.listId === list.id && !t.archived && !t.completed
          ).length;

          return `
            <div class="list-item ${isSelected ? "active" : ""}" role="listitem">
              <button type="button" class="list-select-btn" data-select-list="${escapeHtml(list.id)}">
                <span class="list-color-dot" style="background:${escapeHtml(list.color)}"></span>
                <span class="list-emoji">${escapeHtml(list.emoji || "📌")}</span>
                <span class="list-name">${escapeHtml(list.name)}</span>
              </button>
              <span class="list-count" title="Task attivi">${openCount}</span>
              <div class="list-item-actions">
                <button type="button" class="icon-btn" data-edit-list="${escapeHtml(list.id)}" title="Modifica lista" aria-label="Modifica lista"><svg class="ic" aria-hidden="true"><use href="#i-edit"></use></svg></button>
              </div>
            </div>
          `;
        })
        .join("");

      container.querySelectorAll("[data-select-list]").forEach((btn) => {
        btn.addEventListener("click", () => {
          uiState.activeListId = btn.dataset.selectList;
          uiState.archiveView = false;
          uiState.smartView = null;
          closeMobileSidebar();
          renderAll();
        });
      });

      container.querySelectorAll("[data-edit-list]").forEach((btn) => {
        btn.addEventListener("click", (e) => {
          e.stopPropagation();
          openListModal(btn.dataset.editList);
        });
      });
    }

    function renderTagSelectors() {
      // Selettore tag per nuovo task
      const newTagsEl = document.getElementById("newTaskTagsSelector");
      if (state.tags.length === 0) {
        newTagsEl.innerHTML = `<span style="font-size:0.76rem; color:var(--text-muted);">Nessun tag creato</span>`;
      } else {
        newTagsEl.innerHTML = state.tags
          .map((tag) => {
            const selected = uiState.draftTaskTags.includes(tag.id);
            return `
              <button
                type="button"
                class="tag-pill selectable ${selected ? "selected" : ""}"
                data-draft-tag="${escapeHtml(tag.id)}"
                style="background:${hexToRgba(tag.color, 0.18)}; color:${escapeHtml(tag.color)}; border-color:${hexToRgba(tag.color, 0.45)};"
              >
                <span>#${escapeHtml(tag.name)}</span>
              </button>
            `;
          })
          .join("");

        newTagsEl.querySelectorAll("[data-draft-tag]").forEach((btn) => {
          btn.addEventListener("click", () => {
            const tid = btn.dataset.draftTag;
            if (uiState.draftTaskTags.includes(tid)) {
              uiState.draftTaskTags = uiState.draftTaskTags.filter((x) => x !== tid);
            } else {
              uiState.draftTaskTags.push(tid);
            }
            renderTagSelectors();
          });
        });
      }

      updateDraftTagCount();

      // Filtro tag nella barra filtri
      const filterTagsEl = document.getElementById("filterTagsContainer");
      if (state.tags.length === 0) {
        filterTagsEl.innerHTML = "";
      } else {
        filterTagsEl.innerHTML = state.tags
          .map((tag) => {
            const active = uiState.selectedTagFilters.includes(tag.id);
            return `
              <button
                type="button"
                class="tag-pill selectable ${active ? "selected" : ""}"
                data-filter-tag="${escapeHtml(tag.id)}"
                style="background:${hexToRgba(tag.color, 0.16)}; color:${escapeHtml(tag.color)}; border-color:${hexToRgba(tag.color, 0.4)};"
              >
                <span>#${escapeHtml(tag.name)}</span>
              </button>
            `;
          })
          .join("");

        filterTagsEl.querySelectorAll("[data-filter-tag]").forEach((btn) => {
          btn.addEventListener("click", () => {
            const tid = btn.dataset.filterTag;
            if (uiState.selectedTagFilters.includes(tid)) {
              uiState.selectedTagFilters = uiState.selectedTagFilters.filter((x) => x !== tid);
            } else {
              uiState.selectedTagFilters.push(tid);
            }
            renderTagSelectors();
            renderTasksList();
          });
        });
      }
    }

    function renderBoard() {
      if (uiState.smartView === "today") {
        renderTodayBoard();
        return;
      }
      if (uiState.smartView === "calendar") {
        renderCalendarBoard();
        return;
      }
      if (uiState.smartView === "stats") {
        renderStatsBoard();
        return;
      }
      const list = getActiveList();
      const boardHero = document.getElementById("boardHero");
      const quickAddCard = document.querySelector(".quick-add-card");
      const filterBar = document.querySelector(".filter-bar");
      const tasksContainer = document.getElementById("tasksContainer");

      if (!list) {
        boardHero.style.display = "none";
        quickAddCard.style.display = "none";
        filterBar.style.display = "none";
        tasksContainer.innerHTML = `
          <div class="empty-state">
            <div class="empty-icon">📋</div>
            <h3 class="empty-title">Nessuna Todo List attiva</h3>
            <p class="empty-desc">Crea una nuova lista per iniziare a organizzare i tuoi task oppure ripristina una lista dall'Archivio.</p>
            <div style="display:flex; gap:10px; flex-wrap:wrap; justify-content:center; margin-top:6px;">
              <button type="button" class="btn btn-primary" id="emptyCreateListBtn">＋ Crea Nuova Lista</button>
              <button type="button" class="btn btn-secondary" id="emptyOpenArchiveBtn">📦 Apri Archivio</button>
            </div>
          </div>
        `;
        document.getElementById("emptyCreateListBtn")?.addEventListener("click", () => openListModal(null));
        document.getElementById("emptyOpenArchiveBtn")?.addEventListener("click", () => {
          uiState.archiveView = true;
          renderAll();
        });
        return;
      }

      boardHero.style.display = "flex";
      quickAddCard.style.display = "flex";
      filterBar.style.display = "flex";
      document.getElementById("statsGrid").style.display = "";
      document.querySelector(".progress-wrap").style.display = "";

      const badge = document.getElementById("boardIconBadge");
      badge.textContent = list.emoji || "📌";
      badge.style.background = hexToRgba(list.color, 0.16);
      badge.style.borderColor = hexToRgba(list.color, 0.38);

      document.getElementById("boardTitle").innerHTML = `
        <span>${escapeHtml(list.name)}</span>
        <span style="display:inline-block; width:10px; height:10px; border-radius:999px; background:${escapeHtml(list.color)}"></span>
      `;
      document.getElementById("boardDesc").textContent =
        list.description || "Lista personale locale";

      // Progresso task non archiviati della lista
      const listTasks = state.tasks.filter((t) => t.listId === list.id && !t.archived);
      const total = listTasks.length;
      const done = listTasks.filter((t) => t.completed).length;
      const pct = total === 0 ? 0 : Math.round((done / total) * 100);

      document.getElementById("progressText").textContent = `${done} di ${total} task completati`;
      document.getElementById("progressPercent").textContent = `${pct}%`;
      const fill = document.getElementById("progressFill");
      fill.style.width = `${pct}%`;
      fill.style.backgroundColor = list.color || "var(--accent)";

      renderTasksList();
    }

    function renderTasksList() {
      const list = getActiveList();
      const container = document.getElementById("tasksContainer");
      if (!list) return;

      const q = uiState.searchQuery.trim().toLowerCase();

      const filtered = state.tasks.filter((t) => {
        if (t.listId !== list.id || t.archived) return false;

        if (uiState.statusFilter === "active" && t.completed) return false;
        if (uiState.statusFilter === "completed" && !t.completed) return false;

        if (uiState.priorityFilter !== "all" && t.priority !== uiState.priorityFilter) {
          return false;
        }

        if (uiState.dueFilter === "soon" && !isDueSoon(t)) return false;

        if (uiState.selectedTagFilters.length > 0) {
          const taskTags = Array.isArray(t.tagIds) ? t.tagIds : [];
          const matchesAny = uiState.selectedTagFilters.some((fid) => taskTags.includes(fid));
          if (!matchesAny) return false;
        }

        if (q) {
          const hay = `${t.title || ""} ${t.notes || ""}`.toLowerCase();
          if (!hay.includes(q)) return false;
        }

        return true;
      });

      // Ordine: non completati, priorità, poi scadenza più vicina
      const prioRank = { high: 0, medium: 1, low: 2 };
      filtered.sort((a, b) => {
        if (a.completed !== b.completed) return a.completed ? 1 : -1;
        const byPrio = (prioRank[a.priority] ?? 1) - (prioRank[b.priority] ?? 1);
        if (byPrio) return byPrio;
        return (a.dueDate || "9999-12-31").localeCompare(b.dueDate || "9999-12-31");
      });

      updateFilterControls();
      uiState.visibleTaskIds = filtered.map((t) => t.id);
      renderBulkBar();

      if (filtered.length === 0) {
        const hasFilters =
          q ||
          uiState.statusFilter !== "all" ||
          uiState.priorityFilter !== "all" ||
          uiState.dueFilter ||
          uiState.selectedTagFilters.length > 0;

        container.innerHTML = `
          <div class="empty-state">
            <div class="empty-icon">${hasFilters ? "🔎" : "✨"}</div>
            <h3 class="empty-title">${hasFilters ? "Nessun task corrisponde ai filtri" : "Questa lista è vuota"}</h3>
            <p class="empty-desc">
              ${
                hasFilters
                  ? "Prova a modificare i criteri di ricerca o a reimpostare i filtri attivi."
                  : "Aggiungi il tuo primo task qui sopra per iniziare."
              }
            </p>
            ${
              hasFilters
                ? `<button type="button" class="btn btn-secondary btn-sm" id="resetFiltersBtn">Pulisci filtri</button>`
                : ""
            }
          </div>
        `;
        document.getElementById("resetFiltersBtn")?.addEventListener("click", clearAllFilters);
        return;
      }

      const listAll = state.tasks.filter((t) => t.listId === list.id && !t.archived);
      uiState.commonTagIds = new Set(
        listAll.length > 2
          ? state.tags.map((t) => t.id).filter((id) => listAll.filter((t) => (t.tagIds || []).includes(id)).length / listAll.length > 0.6)
          : []
      );
      const groups = buildTaskGroups(filtered, list);
      renderGroups(container, groups, false);
    }

    function renderGroups(container, groups, showList) {
      container.innerHTML = groups
        .map((g) => {
          const collapsed = !!uiState.collapsedGroups[g.key];
          return `
            <div class="task-group ${collapsed ? "collapsed" : ""}">
              <button type="button" class="group-header" data-toggle-group="${escapeHtml(g.key)}" aria-expanded="${!collapsed}">
                <svg class="ic group-chevron" aria-hidden="true"><use href="#i-chevron"></use></svg>
                <span class="group-dot" style="background:${escapeHtml(g.color)}"></span>
                <span class="group-title">${escapeHtml(g.title)}</span>
                <span class="group-count">${g.tasks.length}</span>
                ${g.hint ? `<span class="group-hint">${escapeHtml(g.hint)}</span>` : ""}
              </button>
              ${collapsed ? "" : `<div class="group-body">${g.tasks.map((task) => renderTaskCardHtml(task, false, showList)).join("")}</div>`}
            </div>
          `;
        })
        .join("");
      attachTaskCardEvents(container);
    }

    function renderTaskCardHtml(task, isArchivedView, showList = false) {
      const prioMap = {
        high: { label: "Alta", cls: "prio-high" },
        medium: { label: "Media", cls: "prio-medium" },
        low: { label: "Bassa", cls: "prio-low" }
      };
      const prio = prioMap[task.priority] || prioMap.medium;
      const dueInfo = getDueStatus(task.dueDate, task.completed);
      const checklist = task.checklist || [];
      const doneItems = checklist.filter((c) => c.done).length;
      const expanded = uiState.expandedNotes.has(task.id);
      const showDetails = isArchivedView || expanded;
      const hasDetails = !!task.notes || checklist.length > 0;
      const selected = uiState.selectedTaskIds.has(task.id);
      const remindCls = task.remindAt && task.remindAt <= localIsoDateTime() ? "overdue" : "";
      const recurLabel = task.recurrence && task.recurrence !== "none" ? RECUR_LABELS[task.recurrence] : "";
      const isOverdue = !!dueInfo && dueInfo.cls === "overdue";

      const tagsHtml = (task.tagIds || [])
        .filter((tid) => isArchivedView || !(uiState.commonTagIds && uiState.commonTagIds.has(tid)))
        .map((tid) => getTagById(tid))
        .filter(Boolean)
        .map(
          (tag) => `
            <span class="tag-pill" style="background:${hexToRgba(tag.color, 0.16)}; color:${escapeHtml(tag.color)}; border-color:${hexToRgba(tag.color, 0.35)};">
              #${escapeHtml(tag.name)}
            </span>
          `
        )
        .join("");

      const parentList = state.lists.find((l) => l.id === task.listId);

      return `
        <article class="task-card ${task.completed ? "completed" : ""} ${isOverdue ? "overdue" : ""} ${selected ? "selected" : ""}" data-task-id="${escapeHtml(task.id)}">
          ${
            !isArchivedView && uiState.selectMode
              ? `<input type="checkbox" class="task-select" data-select-task="${escapeHtml(task.id)}" ${selected ? "checked" : ""} aria-label="Seleziona task" />`
              : ""
          }
          ${
            !isArchivedView
              ? `<button
                  type="button"
                  class="task-checkbox ${task.completed ? "checked" : ""}"
                  data-toggle-task="${escapeHtml(task.id)}"
                  aria-label="${task.completed ? "Segna come non completato" : "Segna come completato"}"
                >${task.completed ? "✓" : ""}</button>`
              : `<span style="font-size:1rem; margin-top:2px;" aria-hidden="true">📦</span>`
          }

          <div class="task-body">
            <div class="task-text" ${isArchivedView ? "" : 'role="button" tabindex="0"'}>${escapeHtml(task.title)}</div>
            ${showDetails && task.notes ? `<div class="task-notes">${escapeHtml(task.notes)}</div>` : ""}
            ${
              showDetails && checklist.length
                ? `<ul class="checklist">${checklist
                    .map(
                      (c, i) => `
                    <li>
                      <label class="${c.done ? "done" : ""}">
                        <input type="checkbox" data-check-task="${escapeHtml(task.id)}" data-check-idx="${i}" ${c.done ? "checked" : ""} ${isArchivedView ? "disabled" : ""} />
                        <span>${escapeHtml(c.text)}</span>
                      </label>
                    </li>`
                    )
                    .join("")}</ul>`
                : ""
            }
            <div class="task-meta-row">
              ${isArchivedView || uiState.groupBy !== "priority" ? `<span class="priority-badge ${prio.cls}">${prio.label}</span>` : ""}
              ${
                hasDetails && !isArchivedView
                  ? `<button type="button" class="notes-toggle ${expanded ? "open" : ""}" data-toggle-notes="${escapeHtml(task.id)}"><svg class="ic" aria-hidden="true"><use href="#i-chevron"></use></svg>${expanded ? "Nascondi dettagli" : "Dettagli"}</button>`
                  : ""
              }
              ${dueInfo ? `<span class="due-badge ${dueInfo.cls}">📅 ${escapeHtml(dueInfo.label)}</span>` : ""}
              ${task.remindAt && !task.completed ? `<span class="remind-badge ${remindCls}">🔔 ${escapeHtml(formatItalianDateTime(task.remindAt))}</span>` : ""}
              ${recurLabel ? `<span class="recur-badge">🔁 ${escapeHtml(recurLabel)}</span>` : ""}
              ${checklist.length ? `<span class="check-badge">☑ ${doneItems}/${checklist.length}</span>` : ""}
              ${(isArchivedView || showList) && parentList ? `<span class="due-badge">📋 ${escapeHtml(parentList.name)}</span>` : ""}
              ${tagsHtml}
            </div>
          </div>

          <div class="task-actions">
            ${
              !isArchivedView
                ? `
                  <button type="button" class="icon-btn" data-edit-task="${escapeHtml(task.id)}" title="Modifica task" aria-label="Modifica task"><svg class="ic" aria-hidden="true"><use href="#i-edit"></use></svg></button>
                  <button type="button" class="icon-btn" data-move-task="${escapeHtml(task.id)}" title="Sposta in altra lista" aria-label="Sposta task"><svg class="ic" aria-hidden="true"><use href="#i-move"></use></svg></button>
                  <button type="button" class="icon-btn" data-archive-task="${escapeHtml(task.id)}" title="Archivia task" aria-label="Archivia task"><svg class="ic" aria-hidden="true"><use href="#i-archive"></use></svg></button>
                  <button type="button" class="icon-btn danger" data-delete-task="${escapeHtml(task.id)}" title="Elimina task" aria-label="Elimina task"><svg class="ic" aria-hidden="true"><use href="#i-trash"></use></svg></button>
                `
                : `
                  <button type="button" class="btn btn-secondary btn-sm" data-restore-task="${escapeHtml(task.id)}">♻️ Ripristina</button>
                  <button type="button" class="btn btn-danger-soft btn-sm" data-purge-task="${escapeHtml(task.id)}">Elimina</button>
                `
            }
          </div>
        </article>
      `;
    }

    function attachTaskCardEvents(container) {
      container.querySelectorAll("[data-toggle-notes]").forEach((btn) => {
        btn.addEventListener("click", (e) => {
          e.stopPropagation();
          const id = btn.dataset.toggleNotes;
          if (uiState.expandedNotes.has(id)) uiState.expandedNotes.delete(id);
          else uiState.expandedNotes.add(id);
          renderTasksList();
          if (uiState.smartView === "today") renderBoard();
        });
      });
      container.querySelectorAll("[data-toggle-group]").forEach((btn) => {
        btn.addEventListener("click", () => {
          const k = btn.dataset.toggleGroup;
          uiState.collapsedGroups[k] = !uiState.collapsedGroups[k];
          persistUi();
          renderBoard();
        });
      });
      container.querySelectorAll(".task-text").forEach((el) => {
        const open = () => {
          const b = el.closest(".task-card").querySelector("[data-edit-task]");
          if (b) b.click();
        };
        el.addEventListener("click", open);
        el.addEventListener("keydown", (e) => {
          if (e.key === "Enter" || e.key === " ") {
            e.preventDefault();
            open();
          }
        });
      });
      container.querySelectorAll("[data-toggle-task]").forEach((btn) => {
        btn.addEventListener("click", () => toggleTaskCompleted(btn.dataset.toggleTask));
      });
      container.querySelectorAll("[data-check-task]").forEach((inp) => {
        inp.addEventListener("change", () => {
          const task = state.tasks.find((t) => t.id === inp.dataset.checkTask);
          const item = task && task.checklist && task.checklist[Number(inp.dataset.checkIdx)];
          if (!item) return;
          item.done = inp.checked;
          persistLocal();
          renderBoard();
        });
      });
      container.querySelectorAll("[data-select-task]").forEach((inp) => {
        inp.addEventListener("change", () => {
          const id = inp.dataset.selectTask;
          if (inp.checked) uiState.selectedTaskIds.add(id);
          else uiState.selectedTaskIds.delete(id);
          renderBulkBar();
        });
      });
      container.querySelectorAll("[data-edit-task]").forEach((btn) => {
        btn.addEventListener("click", () => openEditTaskModal(btn.dataset.editTask));
      });
      container.querySelectorAll("[data-move-task]").forEach((btn) => {
        btn.addEventListener("click", () => openMoveTaskModal(btn.dataset.moveTask));
      });
      container.querySelectorAll("[data-archive-task]").forEach((btn) => {
        btn.addEventListener("click", () => archiveTask(btn.dataset.archiveTask));
      });
      container.querySelectorAll("[data-restore-task]").forEach((btn) => {
        btn.addEventListener("click", () => restoreTask(btn.dataset.restoreTask));
      });
      container.querySelectorAll("[data-delete-task]").forEach((btn) => {
        btn.addEventListener("click", () => deleteTaskWithUndo(btn.dataset.deleteTask));
      });
      container.querySelectorAll("[data-purge-task]").forEach((btn) => {
        btn.addEventListener("click", () => {
          const id = btn.dataset.purgeTask;
          confirmDialog({
            title: "Eliminare il task?",
            message: "Il task verrà eliminato dall'archivio. Puoi annullare subito dopo con Ctrl/⌘+Z.",
            confirmLabel: "Elimina",
            onConfirm: () => deleteTaskWithUndo(id)
          });
        });
      });
    }

    function renderArchive() {
      const listsGrid = document.getElementById("archivedListsGrid");
      const tasksBox = document.getElementById("archivedTasksContainer");

      const archivedLists = state.lists.filter((l) => l.archived);
      if (archivedLists.length === 0) {
        listsGrid.innerHTML = `<div style="font-size:0.84rem; color:var(--text-muted);">Nessuna lista in archivio.</div>`;
      } else {
        listsGrid.innerHTML = archivedLists
          .map((list) => {
            const tCount = state.tasks.filter((t) => t.listId === list.id).length;
            return `
              <div class="archived-list-card">
                <div class="archived-list-header">
                  <div class="archived-list-title">
                    <span class="list-color-dot" style="background:${escapeHtml(list.color)}"></span>
                    <span>${escapeHtml(list.emoji || "📌")} ${escapeHtml(list.name)}</span>
                  </div>
                  <span class="list-count">${tCount} task</span>
                </div>
                <div style="font-size:0.8rem; color:var(--text-secondary);">
                  ${escapeHtml(list.description || "Nessuna descrizione")}
                </div>
                <div class="card-footer-actions">
                  <button type="button" class="btn btn-secondary btn-sm" data-restore-list="${escapeHtml(list.id)}">♻️ Ripristina Lista</button>
                  <button type="button" class="btn btn-danger-soft btn-sm" data-delete-list="${escapeHtml(list.id)}">Elimina</button>
                </div>
              </div>
            `;
          })
          .join("");

        listsGrid.querySelectorAll("[data-restore-list]").forEach((btn) => {
          btn.addEventListener("click", () => restoreList(btn.dataset.restoreList));
        });
        listsGrid.querySelectorAll("[data-delete-list]").forEach((btn) => {
          btn.addEventListener("click", () => {
            const list = state.lists.find((l) => l.id === btn.dataset.deleteList);
            if (!list) return;
            const n = state.tasks.filter((t) => t.listId === list.id).length;
            confirmDialog({
              title: "Eliminare la lista?",
              message: `"${list.name}" e i suoi ${n} task verranno eliminati definitivamente. Puoi annullare subito dopo con Ctrl/⌘+Z.`,
              confirmLabel: "Elimina definitivamente",
              onConfirm: () => deleteListPermanently(list.id)
            });
          });
        });
      }

      const archivedTasks = state.tasks.filter((t) => t.archived);
      if (archivedTasks.length === 0) {
        tasksBox.innerHTML = `<div style="font-size:0.84rem; color:var(--text-muted);">Nessun task archiviato.</div>`;
      } else {
        tasksBox.innerHTML = archivedTasks.map((t) => renderTaskCardHtml(t, true)).join("");
        attachTaskCardEvents(tasksBox);
      }
    }

    function clearAllFilters() {
      uiState.searchQuery = "";
      uiState.statusFilter = "all";
      uiState.priorityFilter = "all";
      uiState.selectedTagFilters = [];
      uiState.dueFilter = null;

      document.getElementById("searchTasksInput").value = "";
      document.getElementById("priorityFilterSelect").value = "all";
      document.querySelectorAll("[data-status-filter]").forEach((b) => {
        b.classList.toggle("active", b.dataset.statusFilter === "all");
      });

      renderTagSelectors();
      renderTasksList();
    }

    /* =========================================================================
       MODALI (LISTA, TASK, SPOSTA TASK, TAG, GESTIONE DATI)
       ========================================================================= */
    let modalReturnFocus = null;

    function openModal({ title, bodyHtml, footerHtml }) {
      if (!document.getElementById("modalBackdrop").classList.contains("open")) {
        modalReturnFocus = document.activeElement;
      }
      document.querySelector(".modal-card").classList.remove("wide");
      document.getElementById("modalTitle").textContent = title;
      document.getElementById("modalBody").innerHTML = bodyHtml;
      document.getElementById("modalFooter").innerHTML = footerHtml;
      document.getElementById("modalBackdrop").classList.add("open");
      document.removeEventListener("keydown", trapModalFocus);
      document.addEventListener("keydown", trapModalFocus);
    }

    function closeModal() {
      document.getElementById("modalBackdrop").classList.remove("open");
      document.removeEventListener("keydown", trapModalFocus);
      if (modalReturnFocus && modalReturnFocus.isConnected) modalReturnFocus.focus();
      modalReturnFocus = null;
    }

    function trapModalFocus(e) {
      if (e.key !== "Tab") return;
      const els = [
        ...document.querySelectorAll(
          "#modalBackdrop button:not([disabled]), #modalBackdrop input:not([disabled]), #modalBackdrop select, #modalBackdrop textarea"
        )
      ].filter((el) => el.offsetParent !== null);
      if (!els.length) return;
      const first = els[0];
      const last = els[els.length - 1];
      const inside = document.getElementById("modalBackdrop").contains(document.activeElement);
      if (!inside) {
        e.preventDefault();
        first.focus();
      } else if (e.shiftKey && document.activeElement === first) {
        e.preventDefault();
        last.focus();
      } else if (!e.shiftKey && document.activeElement === last) {
        e.preventDefault();
        first.focus();
      }
    }

    function confirmDialog({ title, message, confirmLabel = "Conferma", onConfirm }) {
      openModal({
        title,
        bodyHtml: `<p style="margin:0; font-size:0.92rem; color:var(--text-secondary);">${escapeHtml(message)}</p>`,
        footerHtml: `
          <button type="button" class="btn btn-ghost btn-sm" id="cancelModalBtn">Annulla</button>
          <button type="button" class="btn btn-danger-soft btn-sm" id="confirmActionBtn">${escapeHtml(confirmLabel)}</button>`
      });
      document.getElementById("cancelModalBtn").addEventListener("click", closeModal);
      document.getElementById("confirmActionBtn").addEventListener("click", () => {
        closeModal();
        onConfirm();
      });
      setTimeout(() => document.getElementById("cancelModalBtn")?.focus(), 30);
    }

    function openListModal(existingListId = null) {
      const existing = existingListId ? state.lists.find((l) => l.id === existingListId) : null;
      let selectedColor = existing ? existing.color : COLOR_PALETTE[0].hex;
      let selectedEmoji = existing ? existing.emoji : "📌";

      const swatchesHtml = COLOR_PALETTE.map(
        (c) => `
          <button
            type="button"
            class="swatch-btn ${c.hex === selectedColor ? "active" : ""}"
            data-swatch="${c.hex}"
            style="background:${c.hex}"
            title="${c.name}"
            aria-label="${c.name}"
          ></button>
        `
      ).join("");

      const emojisHtml = EMOJI_PRESETS.map(
        (em) => `
          <button
            type="button"
            class="icon-btn ${em === selectedEmoji ? "active" : ""}"
            data-emoji-pick="${em}"
            style="width:34px; height:34px; font-size:1.05rem; ${
              em === selectedEmoji ? "background:var(--bg-active); outline:2px solid var(--accent);" : ""
            }"
          >${em}</button>
        `
      ).join("");

      openModal({
        title: existing ? "Modifica Todo List" : "Nuova Todo List",
        bodyHtml: `
          <div class="form-field">
            <label class="form-label" for="modalListName">Nome della lista</label>
            <input type="text" id="modalListName" class="input" value="${escapeHtml(existing ? existing.name : "")}" placeholder="Es. Viaggi, Studio, Progetto..." required />
          </div>
          <div class="form-field">
            <label class="form-label" for="modalListDesc">Descrizione (opzionale)</label>
            <input type="text" id="modalListDesc" class="input" value="${escapeHtml(existing ? existing.description || "" : "")}" placeholder="Breve nota sullo scopo della lista" />
          </div>
          <div class="form-field">
            <span class="form-label">Icona / Emoji</span>
            <div style="display:flex; flex-wrap:wrap; gap:6px; align-items:center;">
              ${emojisHtml}
              <input type="text" id="modalCustomEmoji" class="input" style="width:74px; text-align:center;" value="${escapeHtml(selectedEmoji)}" maxlength="4" title="Emoji personalizzata" />
            </div>
          </div>
          <div class="form-field">
            <span class="form-label">Colore distintivo</span>
            <div class="color-swatches">${swatchesHtml}</div>
          </div>
        `,
        footerHtml: `
          <button type="button" class="btn btn-ghost btn-sm" id="cancelModalBtn">Annulla</button>
          <button type="button" class="btn btn-primary btn-sm" id="saveListModalBtn">${existing ? "Salva Modifiche" : "Crea Lista"}</button>
        `
      });

      document.getElementById("cancelModalBtn").addEventListener("click", closeModal);

      document.querySelectorAll("[data-swatch]").forEach((btn) => {
        btn.addEventListener("click", () => {
          selectedColor = btn.dataset.swatch;
          document.querySelectorAll("[data-swatch]").forEach((s) => s.classList.remove("active"));
          btn.classList.add("active");
        });
      });

      document.querySelectorAll("[data-emoji-pick]").forEach((btn) => {
        btn.addEventListener("click", () => {
          selectedEmoji = btn.dataset.emojiPick;
          document.getElementById("modalCustomEmoji").value = selectedEmoji;
          document.querySelectorAll("[data-emoji-pick]").forEach((eBtn) => {
            const active = eBtn.dataset.emojiPick === selectedEmoji;
            eBtn.style.background = active ? "var(--bg-active)" : "transparent";
            eBtn.style.outline = active ? "2px solid var(--accent)" : "none";
          });
        });
      });

      document.getElementById("modalCustomEmoji").addEventListener("input", (e) => {
        const val = e.target.value.trim();
        if (val) selectedEmoji = val;
      });

      document.getElementById("saveListModalBtn").addEventListener("click", () => {
        const nameInput = document.getElementById("modalListName");
        const name = nameInput.value.trim();
        if (!name) {
          nameInput.focus();
          showToast("Inserisci un nome per la lista", "⚠️");
          return;
        }
        const desc = document.getElementById("modalListDesc").value.trim();
        const customEm = document.getElementById("modalCustomEmoji").value.trim();
        const finalEmoji = customEm || selectedEmoji || "📌";

        if (existing) {
          existing.name = name;
          existing.description = desc;
          existing.emoji = finalEmoji;
          existing.color = selectedColor;
          showToast(`Lista "${name}" aggiornata`, "✅");
        } else {
          const newList = {
            id: uid("list"),
            name,
            description: desc,
            emoji: finalEmoji,
            color: selectedColor,
            archived: false,
            createdAt: new Date().toISOString()
          };
          state.lists.push(newList);
          uiState.activeListId = newList.id;
          uiState.archiveView = false;
          showToast(`Lista "${name}" creata`, "🎉");
        }

        persistLocal();
        closeModal();
        renderAll();
      });

      setTimeout(() => document.getElementById("modalListName")?.focus(), 40);
    }

    function openEditTaskModal(taskId) {
      const task = state.tasks.find((t) => t.id === taskId);
      if (!task) return;
      let editTagIds = [...(task.tagIds || [])];

      const renderEditTags = () => {
        const box = document.getElementById("editTaskTagsBox");
        if (!box) return;
        box.innerHTML = state.tags
          .map((tag) => {
            const sel = editTagIds.includes(tag.id);
            return `
              <button
                type="button"
                class="tag-pill selectable ${sel ? "selected" : ""}"
                data-edit-tag="${escapeHtml(tag.id)}"
                style="background:${hexToRgba(tag.color, 0.16)}; color:${escapeHtml(tag.color)}; border-color:${hexToRgba(tag.color, 0.4)};"
              >#${escapeHtml(tag.name)}</button>
            `;
          })
          .join("");

        box.querySelectorAll("[data-edit-tag]").forEach((btn) => {
          btn.addEventListener("click", () => {
            const tid = btn.dataset.editTag;
            if (editTagIds.includes(tid)) {
              editTagIds = editTagIds.filter((x) => x !== tid);
            } else {
              editTagIds.push(tid);
            }
            renderEditTags();
          });
        });
      };

      const recurOptions = Object.entries(RECUR_LABELS)
        .map(([k, v]) => `<option value="${k}" ${(task.recurrence || "none") === k ? "selected" : ""}>${v}</option>`)
        .join("");

      openModal({
        title: "Modifica Task",
        bodyHtml: `
          <div class="form-field">
            <label class="form-label" for="editTaskTitle">Testo del task</label>
            <input type="text" id="editTaskTitle" class="input" value="${escapeHtml(task.title)}" required />
          </div>
          <div style="display:grid; grid-template-columns:1fr 1fr; gap:10px;">
            <div class="form-field">
              <label class="form-label" for="editTaskPriority">Priorità</label>
              <select id="editTaskPriority" class="select">
                <option value="low" ${task.priority === "low" ? "selected" : ""}>🟢 Bassa</option>
                <option value="medium" ${task.priority === "medium" ? "selected" : ""}>🟡 Media</option>
                <option value="high" ${task.priority === "high" ? "selected" : ""}>🔴 Alta</option>
              </select>
            </div>
            <div class="form-field">
              <label class="form-label" for="editTaskDue">Scadenza</label>
              <input type="date" id="editTaskDue" class="input" value="${escapeHtml(task.dueDate || "")}" />
            </div>
          </div>
          <div style="display:grid; grid-template-columns:1fr 1fr; gap:10px;">
            <div class="form-field">
              <label class="form-label" for="editTaskRemind">Promemoria</label>
              <input type="datetime-local" id="editTaskRemind" class="input" value="${escapeHtml(task.remindAt || "")}" />
            </div>
            <div class="form-field">
              <label class="form-label" for="editTaskRecur">Ripetizione</label>
              <select id="editTaskRecur" class="select">${recurOptions}</select>
            </div>
          </div>
          <div class="form-field">
            <span class="form-label">Tag</span>
            <div class="tags-selector" id="editTaskTagsBox"></div>
          </div>
          <div class="form-field">
            <label class="form-label" for="editTaskChecklist">Checklist (una voce per riga)</label>
            <textarea id="editTaskChecklist" class="textarea" rows="3">${escapeHtml((task.checklist || []).map((c) => c.text).join("\n"))}</textarea>
          </div>
          <div class="form-field">
            <label class="form-label" for="editTaskNotes">Note</label>
            <textarea id="editTaskNotes" class="textarea" rows="3">${escapeHtml(task.notes || "")}</textarea>
          </div>
        `,
        footerHtml: `
          <button type="button" class="btn btn-ghost btn-sm" id="cancelModalBtn">Annulla</button>
          <button type="button" class="btn btn-primary btn-sm" id="saveEditTaskBtn">Salva Task</button>
        `
      });

      renderEditTags();
      document.getElementById("cancelModalBtn").addEventListener("click", closeModal);
      document.getElementById("saveEditTaskBtn").addEventListener("click", () => {
        const title = document.getElementById("editTaskTitle").value.trim();
        if (!title) {
          showToast("Il task non può essere vuoto", "⚠️");
          return;
        }
        task.title = title;
        task.priority = document.getElementById("editTaskPriority").value;
        task.dueDate = document.getElementById("editTaskDue").value;

        const remind = document.getElementById("editTaskRemind").value;
        const newRemind = ISO_DATETIME_RE.test(remind) ? remind : "";
        if (newRemind !== (task.remindAt || "")) task.notifiedFor = "";
        task.remindAt = newRemind;
        if (newRemind) ensureNotifPermission();

        task.recurrence = document.getElementById("editTaskRecur").value;
        task.checklist = parseChecklistText(document.getElementById("editTaskChecklist").value, task.checklist || []);
        task.notes = document.getElementById("editTaskNotes").value.trim();
        task.tagIds = editTagIds;

        persistLocal();
        closeModal();
        renderAll();
        showToast("Task aggiornato", "✅", undoAction());
      });
    }

    function openMoveTaskModal(taskId) {
      const task = state.tasks.find((t) => t.id === taskId);
      if (!task) return;
      const availableLists = state.lists.filter((l) => !l.archived);

      openModal({
        title: "Sposta Task in un'altra Lista",
        bodyHtml: `
          <p style="margin:0; font-size:0.86rem; color:var(--text-secondary);">Task: <strong>${escapeHtml(task.title)}</strong></p>
          <div class="form-field">
            <label class="form-label" for="moveTargetListSelect">Lista di destinazione</label>
            <select id="moveTargetListSelect" class="select">
              ${availableLists
                .map(
                  (l) =>
                    `<option value="${escapeHtml(l.id)}" ${l.id === task.listId ? "selected" : ""}>${escapeHtml(l.emoji || "📌")} ${escapeHtml(l.name)}</option>`
                )
                .join("")}
            </select>
          </div>
        `,
        footerHtml: `
          <button type="button" class="btn btn-ghost btn-sm" id="cancelModalBtn">Annulla</button>
          <button type="button" class="btn btn-primary btn-sm" id="confirmMoveTaskBtn">Sposta</button>
        `
      });

      document.getElementById("cancelModalBtn").addEventListener("click", closeModal);
      document.getElementById("confirmMoveTaskBtn").addEventListener("click", () => {
        const targetId = document.getElementById("moveTargetListSelect").value;
        task.listId = targetId;
        uiState.activeListId = targetId;
        persistLocal();
        closeModal();
        renderAll();
        showToast("Task spostato", "↪");
      });
    }

    function openTagManagerModal() {
      let chosenColor = COLOR_PALETTE[1].hex;

      const renderTagBody = () => {
        const swatches = COLOR_PALETTE.map(
          (c) => `
            <button
              type="button"
              class="swatch-btn ${c.hex === chosenColor ? "active" : ""}"
              data-tag-swatch="${c.hex}"
              style="background:${c.hex}; width:24px; height:24px;"
              title="${c.name}"
            ></button>
          `
        ).join("");

        const existingRows =
          state.tags.length === 0
            ? `<div style="font-size:0.83rem; color:var(--text-muted);">Nessun tag presente.</div>`
            : state.tags
                .map(
                  (t) => `
                    <div style="display:flex; align-items:center; justify-content:space-between; gap:8px; padding:7px 10px; background:var(--bg-surface-2); border-radius:var(--radius-sm); border:1px solid var(--border-subtle);">
                      <span class="tag-pill" style="background:${hexToRgba(t.color, 0.18)}; color:${escapeHtml(t.color)}; border-color:${hexToRgba(t.color, 0.4)};">#${escapeHtml(t.name)}</span>
                      <button type="button" class="icon-btn danger" data-remove-tag="${escapeHtml(t.id)}" title="Elimina tag"><svg class="ic" aria-hidden="true"><use href="#i-trash"></use></svg></button>
                    </div>
                  `
                )
                .join("");

        document.getElementById("modalBody").innerHTML = `
          <div class="form-field">
            <label class="form-label" for="newTagNameInput">Crea nuovo tag</label>
            <div style="display:flex; gap:8px;">
              <input type="text" id="newTagNameInput" class="input" style="flex:1;" placeholder="Es. Urgente, Studio, Acquisti..." />
              <button type="button" class="btn btn-primary btn-sm" id="createTagBtn">Aggiungi</button>
            </div>
          </div>
          <div class="form-field">
            <span class="form-label">Colore tag</span>
            <div class="color-swatches">${swatches}</div>
          </div>
          <div class="form-field">
            <span class="form-label">Tag esistenti (${state.tags.length})</span>
            <div style="display:flex; flex-direction:column; gap:6px; max-height:220px; overflow-y:auto;">
              ${existingRows}
            </div>
          </div>
        `;

        document.querySelectorAll("[data-tag-swatch]").forEach((btn) => {
          btn.addEventListener("click", () => {
            chosenColor = btn.dataset.tagSwatch;
            renderTagBody();
          });
        });

        document.getElementById("createTagBtn").addEventListener("click", () => {
          const inp = document.getElementById("newTagNameInput");
          const name = inp.value.trim();
          if (!name) {
            inp.focus();
            return;
          }
          state.tags.push({ id: uid("tag"), name, color: chosenColor });
          persistLocal();
          renderTagSelectors();
          renderTasksList();
          renderTagBody();
          showToast(`Tag "#${name}" creato`, "🏷️");
        });

        document.querySelectorAll("[data-remove-tag]").forEach((btn) => {
          btn.addEventListener("click", () => {
            const tid = btn.dataset.removeTag;
            state.tags = state.tags.filter((t) => t.id !== tid);
            state.tasks.forEach((tk) => {
              tk.tagIds = (tk.tagIds || []).filter((id) => id !== tid);
            });
            uiState.draftTaskTags = uiState.draftTaskTags.filter((id) => id !== tid);
            uiState.selectedTagFilters = uiState.selectedTagFilters.filter((id) => id !== tid);
            persistLocal();
            renderTagSelectors();
            renderTasksList();
            renderTagBody();
            showToast("Tag rimosso", "🗑️");
          });
        });
      };

      openModal({
        title: "Gestione Tag Colorati",
        bodyHtml: "",
        footerHtml: `<button type="button" class="btn btn-primary btn-sm" id="closeTagModalBtn">Chiudi</button>`
      });
      renderTagBody();
      document.getElementById("closeTagModalBtn").addEventListener("click", closeModal);
    }

    function openDataSettingsModal() {
      openModal({
        title: "Gestione Dati Locali & Ripristino",
        bodyHtml: `
          <p style="margin:0; font-size:0.86rem; color:var(--text-secondary);">
            Tutti i dati risiedono nel tuo browser (<code>localStorage</code>) e/o in un file <code>.json</code> scelto sul disco.
          </p>
          <div style="display:flex; flex-direction:column; gap:10px; margin-top:4px;">
            <button type="button" class="btn btn-secondary" id="restoreDemoDataBtn">🔄 Ripristina dati di esempio iniziali</button>
            <button type="button" class="btn btn-danger-soft" id="wipeAllDataBtn">⚠️ Svuota tutto e ricomincia da zero</button>
          </div>
        `,
        footerHtml: `<button type="button" class="btn btn-ghost btn-sm" id="cancelModalBtn">Chiudi</button>`
      });

      document.getElementById("cancelModalBtn").addEventListener("click", closeModal);
      document.getElementById("restoreDemoDataBtn").addEventListener("click", () => {
        confirmDialog({
          title: "Ripristinare i dati di esempio?",
          message: "I dati attuali verranno sostituiti. Puoi tornare indietro con Ctrl/⌘+Z.",
          confirmLabel: "Ripristina",
          onConfirm: () => {
            state = createDemoData();
            fileHandle = null;
            uiState.activeListId = null;
            uiState.smartView = null;
            uiState.selectedTagFilters = [];
            uiState.draftTaskTags = [];
            uiState.selectedTaskIds = new Set();
            persistLocal();
            renderAll();
            showToast("Dati di esempio ripristinati", "🔄");
          }
        });
      });

      document.getElementById("wipeAllDataBtn").addEventListener("click", () => {
        confirmDialog({
          title: "Svuotare tutto?",
          message: "Tutte le liste e i task verranno eliminati. Puoi tornare indietro con Ctrl/⌘+Z.",
          confirmLabel: "Svuota tutto",
          onConfirm: () => {
            const now = new Date().toISOString();
            state = {
              version: 1,
              updatedAt: now,
              lastFileSavedAt: null,
              lastFileName: null,
              tags: [
                { id: uid("tag"), name: "Urgente", color: "#ef4444" },
                { id: uid("tag"), name: "Lavoro", color: "#6366f1" }
              ],
              lists: [
                {
                  id: uid("list"),
                  name: "La mia Lista",
                  description: "",
                  emoji: "📌",
                  color: "#6366f1",
                  archived: false,
                  createdAt: now
                }
              ],
              tasks: []
            };
            fileHandle = null;
            uiState.activeListId = state.lists[0].id;
            uiState.smartView = null;
            uiState.selectedTagFilters = [];
            uiState.draftTaskTags = [];
            uiState.selectedTaskIds = new Set();
            persistLocal();
            renderAll();
            showToast("Spazio svuotato", "🧹");
          }
        });
      });
    }

    /* =========================================================================
       MOBILE SIDEBAR
       ========================================================================= */
    function openMobileSidebar() {
      document.getElementById("sidebar").classList.add("open");
      document.getElementById("sidebarOverlay").classList.add("open");
    }

    function closeMobileSidebar() {
      document.getElementById("sidebar").classList.remove("open");
      document.getElementById("sidebarOverlay").classList.remove("open");
    }

    /* =========================================================================
       EVENT LISTENERS INIZIALI
       ========================================================================= */
    function bindEvents() {
      // Tema
      document.getElementById("themeToggleBtn").addEventListener("click", () => {
        const cur = document.documentElement.getAttribute("data-theme");
        applyTheme(cur === "dark" ? "light" : "dark");
      });

      // Sidebar mobile
      document.getElementById("mobileMenuBtn").addEventListener("click", openMobileSidebar);
      document.getElementById("sidebarOverlay").addEventListener("click", closeMobileSidebar);

      // Liste & Archivio
      document.getElementById("newListBtn").addEventListener("click", () => openListModal(null));
      document.getElementById("editCurrentListBtn").addEventListener("click", () => {
        const l = getActiveList();
        if (l) openListModal(l.id);
      });
      document.getElementById("moveListUpBtn").addEventListener("click", () => {
        const l = getActiveList();
        if (l) moveList(l.id, -1);
      });
      document.getElementById("moveListDownBtn").addEventListener("click", () => {
        const l = getActiveList();
        if (l) moveList(l.id, 1);
      });
      document.getElementById("archiveCurrentListBtn").addEventListener("click", () => {
        const l = getActiveList();
        if (l) archiveList(l.id);
      });
      document.getElementById("archiveCompletedBtn").addEventListener("click", archiveCompletedInCurrentList);

      document.getElementById("toggleArchiveViewBtn").addEventListener("click", () => {
        uiState.archiveView = !uiState.archiveView;
        closeMobileSidebar();
        renderAll();
      });
      document.getElementById("backToActiveBtn").addEventListener("click", () => {
        uiState.archiveView = false;
        renderAll();
      });

      document.getElementById("openTagManagerBtn").addEventListener("click", () => {
        closeMobileSidebar();
        openTagManagerModal();
      });

      // Aggiungi task
      document.getElementById("toggleNewTaskNotesBtn").addEventListener("click", () => {
        uiState.draftNotesOpen = !uiState.draftNotesOpen;
        document.getElementById("newTaskNotesWrap").style.display = uiState.draftNotesOpen ? "block" : "none";
        if (uiState.draftNotesOpen) {
          document.getElementById("newTaskNotes").focus();
        }
      });

      document.getElementById("addTaskForm").addEventListener("submit", (e) => {
        e.preventDefault();
        const list = getActiveList();
        if (!list) return;

        const titleInp = document.getElementById("newTaskText");
        const title = titleInp.value.trim();
        if (!title) {
          titleInp.focus();
          return;
        }

        const priority = document.getElementById("newTaskPriority").value;
        const dueDate = document.getElementById("newTaskDue").value;
        const remind = document.getElementById("newTaskRemind").value;
        const notes = document.getElementById("newTaskNotes").value.trim();
        if (ISO_DATETIME_RE.test(remind)) ensureNotifPermission();

        state.tasks.unshift(
          makeTask({
            listId: list.id,
            title,
            notes,
            priority,
            dueDate,
            remindAt: ISO_DATETIME_RE.test(remind) ? remind : "",
            tagIds: [...uiState.draftTaskTags]
          })
        );

        titleInp.value = "";
        document.getElementById("newTaskDue").value = "";
        document.getElementById("newTaskRemind").value = "";
        document.getElementById("newTaskNotes").value = "";
        uiState.draftTaskTags = [];

        persistLocal();
        renderTagSelectors();
        renderAll();
        titleInp.focus();
      });

      // Selezione multipla e ottimizzazione AI
      document.getElementById("toggleSelectModeBtn").addEventListener("click", () => {
        uiState.selectMode = !uiState.selectMode;
        if (!uiState.selectMode) uiState.selectedTaskIds = new Set();
        renderBoard();
      });
      document.getElementById("aiOptimizeBtn").addEventListener("click", openAiOptimizeModal);

      const bulk = document.getElementById("bulkBar");
      bulk.addEventListener("click", (e) => {
        const b = e.target.closest("[data-bulk]");
        if (b && !b.disabled) handleBulk(b.dataset.bulk, null);
      });
      bulk.addEventListener("change", (e) => {
        if (e.target.matches("[data-bulk-prio]") && e.target.value) handleBulk("priority", e.target.value);
      });

      // Promemoria in pagina
      document.getElementById("reminderStack").addEventListener("click", (e) => {
        const btn = e.target.closest("button[data-rem-id]");
        if (!btn) return;
        const id = btn.dataset.remId;
        const task = state.tasks.find((t) => t.id === id);
        uiState.activeReminders = uiState.activeReminders.filter((x) => x !== id);
        const action = btn.dataset.remAction;
        if (task && action === "hour") {
          task.remindAt = localIsoDateTime(new Date(Date.now() + 3600000));
          task.notifiedFor = "";
          persistLocal();
          showToast(`Promemoria rinviato alle ${task.remindAt.slice(11)}`, "🔔", undoAction());
        } else if (task && action === "tomorrow") {
          const d = new Date();
          d.setDate(d.getDate() + 1);
          task.remindAt = `${formatIsoDate(d)}T09:00`;
          task.notifiedFor = "";
          persistLocal();
          showToast(`Promemoria rinviato a domani alle 09:00`, "🔔", undoAction());
        } else if (task && action === "done") {
          toggleTaskCompleted(id);
          return;
        }
        renderAll();
      });

      // Filtri e ricerca
      document.getElementById("searchTasksInput").addEventListener("input", (e) => {
        uiState.searchQuery = e.target.value;
        renderTasksList();
      });

      document.querySelectorAll("[data-status-filter]").forEach((btn) => {
        btn.addEventListener("click", () => {
          uiState.statusFilter = btn.dataset.statusFilter;
          document.querySelectorAll("[data-status-filter]").forEach((b) => {
            b.classList.toggle("active", b === btn);
          });
          renderTasksList();
        });
      });

      document.getElementById("priorityFilterSelect").addEventListener("change", (e) => {
        uiState.priorityFilter = e.target.value;
        renderTasksList();
      });

      // File JSON / Backup / Calendario
      // Salvataggio, apertura, copia e cancellazione dati ora sono in Impostazioni: qui i pulsanti non ci sono più.
      document.getElementById("exportJsonBtn")?.addEventListener("click", () => {
        const stamp = new Date().toISOString().slice(0, 10);
        downloadJsonFile(`todo-hub-backup-${stamp}.json`);
      });
      document.getElementById("importJsonBtn")?.addEventListener("click", () => {
        document.getElementById("fallbackFileInput").value = "";
        document.getElementById("fallbackFileInput").click();
      });
      document.getElementById("exportIcsBtn").addEventListener("click", exportRemindersIcs);
      document.getElementById("batchImportBtn").addEventListener("click", openBatchImportModal);
      document.getElementById("enableNotifBtn").addEventListener("click", enableNotifications);

      document.getElementById("fallbackFileInput").addEventListener("change", (e) => {
        const file = e.target.files && e.target.files[0];
        if (!file) return;
        const reader = new FileReader();
        reader.onload = (ev) => {
          applyImportedJson(String(ev.target.result || ""), file.name, null);
        };
        reader.readAsText(file);
      });

      document.getElementById("resetDemoBtn")?.addEventListener("click", openDataSettingsModal);

      // Chiusura modale
      document.getElementById("closeModalBtn").addEventListener("click", closeModal);
      document.getElementById("modalBackdrop").addEventListener("click", (e) => {
        if (e.target.id === "modalBackdrop") closeModal();
      });

      document.addEventListener("keydown", (e) => {
        if (e.key === "Escape") {
          closeModal();
          closeMobileSidebar();
        }
      });
    }

    /* =========================================================================
       AVVIO APPLICAZIONE
       ========================================================================= */
    /* =========================================================================
       AVVIO APPLICAZIONE
       ========================================================================= */

    /* =========================================================================
       RIEPILOGO, GRUPPI E FILTRI (vista semplificata)
       ========================================================================= */
    function isDueSoon(t) {
      if (!t.dueDate || t.completed) return false;
      const [y, m, d] = String(t.dueDate).split("-").map(Number);
      if (!y || !m || !d) return false;
      const due = new Date(y, m - 1, d);
      const today = new Date();
      today.setHours(0, 0, 0, 0);
      return (due - today) / 86400000 <= 7;
    }

    function getPrimaryTagId(task, commonTagIds) {
      const valid = (task.tagIds || []).filter((id) => getTagById(id));
      return valid.find((id) => !commonTagIds.has(id)) || valid[0] || null;
    }

    function buildTaskGroups(tasks, list) {
      const open = tasks.filter((t) => !t.completed);
      const done = tasks.filter((t) => t.completed);
      const groups = [];

      if (uiState.groupBy === "priority") {
        const defs = [
          { p: "high", title: "Priorità alta", color: "var(--danger)", hint: "da fare per prime" },
          { p: "medium", title: "Priorità media", color: "var(--warning)", hint: "" },
          { p: "low", title: "Priorità bassa", color: "var(--text-muted)", hint: "quando c'è tempo" }
        ];
        defs.forEach((d) => {
          const g = open.filter((t) => (t.priority || "medium") === d.p);
          if (g.length) groups.push({ key: "prio-" + d.p, title: d.title, color: d.color, hint: d.hint, tasks: g });
        });
      } else if (uiState.groupBy === "tag") {
        // i tag presenti su tutti i task della lista (es. "Proposta") non servono a dividere
        const listTasks = state.tasks.filter((t) => t.listId === list.id && !t.archived);
        const commonTagIds = new Set(
          state.tags
            .map((t) => t.id)
            .filter((id) => listTasks.length > 2 && listTasks.filter((t) => (t.tagIds || []).includes(id)).length / listTasks.length > 0.6)
        );
        const byTag = new Map();
        open.forEach((t) => {
          const k = getPrimaryTagId(t, commonTagIds) || "__none";
          if (!byTag.has(k)) byTag.set(k, []);
          byTag.get(k).push(t);
        });
        const ordered = state.tags.filter((t) => byTag.has(t.id));
        ordered.forEach((tag) =>
          groups.push({ key: "tag-" + tag.id, title: tag.name, color: tag.color, hint: "", tasks: byTag.get(tag.id) })
        );
        if (byTag.has("__none")) groups.push({ key: "tag-none", title: "Senza area", color: "var(--border-strong)", hint: "", tasks: byTag.get("__none") });
      } else if (open.length) {
        groups.push({ key: "all-open", title: "Da fare", color: "var(--accent)", hint: "", tasks: open });
      }

      if (done.length) groups.push({ key: "done", title: "Completati", color: "var(--success)", hint: "", tasks: done });
      return groups;
    }

    function setStatusFilter(value) {
      uiState.statusFilter = value;
      document.querySelectorAll("[data-status-filter]").forEach((b) => b.classList.toggle("active", b.dataset.statusFilter === value));
    }

    function renderStats(list) {
      const box = document.getElementById("statsGrid");
      if (!box || !list) return;
      const all = state.tasks.filter((t) => t.listId === list.id && !t.archived);
      const open = all.filter((t) => !t.completed);
      const high = open.filter((t) => t.priority === "high");
      const soon = open.filter(isDueSoon);
      const done = all.length - open.length;
      const pct = all.length ? Math.round((done / all.length) * 100) : 0;

      const isOn = {
        open: uiState.statusFilter === "active" && uiState.priorityFilter === "all" && !uiState.dueFilter,
        high: uiState.priorityFilter === "high" && uiState.statusFilter === "active",
        soon: uiState.dueFilter === "soon",
        done: uiState.statusFilter === "completed"
      };
      const card = (k, num, label, sub, tone) => `
        <button type="button" class="stat-card ${tone} ${isOn[k] ? "on" : ""}" data-stat="${k}" title="Clic per filtrare, di nuovo per tornare a tutti">
          <span class="stat-num">${num}</span>
          <span class="stat-label">${label}</span>
          <span class="stat-sub">${sub}</span>
        </button>`;
      box.innerHTML =
        card("open", open.length, "Da fare", `su ${all.length} totali`, "tone-accent") +
        card("high", high.length, "Priorità alta", high.length ? "da fare per prime" : "nessuna urgenza", "tone-danger") +
        card("soon", soon.length, "In scadenza", "entro 7 giorni o scaduti", "tone-warning") +
        card("done", done, "Completati", `${pct}% della lista`, "tone-success");

      box.querySelectorAll("[data-stat]").forEach((btn) => {
        btn.addEventListener("click", () => {
          const k = btn.dataset.stat;
          const wasOn = isOn[k];
          uiState.priorityFilter = "all";
          uiState.dueFilter = null;
          setStatusFilter("all");
          if (!wasOn) {
            if (k === "open") setStatusFilter("active");
            if (k === "high") { setStatusFilter("active"); uiState.priorityFilter = "high"; }
            if (k === "soon") uiState.dueFilter = "soon";
            if (k === "done") setStatusFilter("completed");
          }
          document.getElementById("priorityFilterSelect").value = uiState.priorityFilter;
          renderTasksList();
        });
      });
    }

    function updateFilterControls() {
      const n = (uiState.priorityFilter !== "all" ? 1 : 0) + uiState.selectedTagFilters.length + (uiState.dueFilter ? 1 : 0);
      const cnt = document.getElementById("filterCount");
      if (cnt) cnt.textContent = n ? String(n) : "";
      document.getElementById("toggleFiltersBtn")?.classList.toggle("has-active", n > 0);
      document.getElementById("toggleFiltersBtn")?.classList.toggle("is-open", uiState.filtersOpen);
      const panel = document.getElementById("filterPanel");
      if (panel) panel.hidden = !uiState.filtersOpen;
      document.querySelectorAll("[data-group-by]").forEach((b) => b.classList.toggle("active", b.dataset.groupBy === uiState.groupBy));
      renderStats(getActiveList());
    }

    function updateDraftTagCount() {
      const el = document.getElementById("draftTagCount");
      if (el) el.textContent = uiState.draftTaskTags.length ? String(uiState.draftTaskTags.length) : "";
      const wrap = document.getElementById("newTaskTagsWrap");
      if (wrap) wrap.hidden = !uiState.draftTagsOpen;
      document.getElementById("toggleNewTaskTagsBtn")?.classList.toggle("is-open", uiState.draftTagsOpen);
    }

    function bindSimplifiedViewEvents() {
      document.querySelectorAll("[data-group-by]").forEach((btn) => {
        btn.addEventListener("click", () => {
          uiState.groupBy = btn.dataset.groupBy;
          persistUi();
          renderTasksList();
        });
      });
      document.getElementById("toggleFiltersBtn").addEventListener("click", () => {
        uiState.filtersOpen = !uiState.filtersOpen;
        updateFilterControls();
      });
      document.getElementById("clearFiltersBtn").addEventListener("click", clearAllFilters);
      document.getElementById("toggleNewTaskTagsBtn").addEventListener("click", () => {
        uiState.draftTagsOpen = !uiState.draftTagsOpen;
        updateDraftTagCount();
      });
    }


    /* =========================================================================
       ASSISTENTE AI (OpenAI o Claude) — chiamate dirette dal browser
       La chiave resta in localStorage di questo browser, mai nei file JSON.
       ========================================================================= */
    const AI_KEY = "chrome_todo_hub_ai_v1";
    const AI_DEFAULTS = {
      provider: "bedrock",
      openaiKey: "",
      openaiModel: "gpt-6.1-terra",
      anthropicKey: "",
      anthropicModel: "claude-haiku-5-5",
      sendNotes: true
    };
    let aiFlowId = 0;

    function loadAiSettings() {
      try {
        const s = JSON.parse(localStorage.getItem(AI_KEY) || "{}");
        const provider = ["openai", "anthropic", "bedrock"].includes(s.provider) ? s.provider : "bedrock";
        return { ...AI_DEFAULTS, ...s, provider };
      } catch (e) {
        return { ...AI_DEFAULTS };
      }
    }
    function saveAiSettings(s) {
      localStorage.setItem(AI_KEY, JSON.stringify(s));
    }
    function aiActive(s = loadAiSettings()) {
      if (s.provider === "bedrock") return { key: "server", model: "bedrock", label: "Bedrock" };
      return s.provider === "openai"
        ? { key: s.openaiKey, model: s.openaiModel || AI_DEFAULTS.openaiModel, label: "OpenAI" }
        : { key: s.anthropicKey, model: s.anthropicModel, label: "Claude" };
    }
    function aiIsReady() {
      const a = aiActive();
      return !!(a.key && a.model);
    }

    function todayIso() {
      const d = new Date();
      return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, "0")}-${String(d.getDate()).padStart(2, "0")}`;
    }
    function todayLabel() {
      return new Date().toLocaleDateString("it-IT", { weekday: "long", day: "numeric", month: "long", year: "numeric" });
    }

    function friendlyAiError(status, msg) {
      if (status === 401 || status === 403) return "Chiave API non valida o senza permessi. Controllala nelle impostazioni AI.";
      if (status === 404) return `Modello non trovato o non disponibile per questa chiave. ${msg || ""}`.trim();
      if (status === 429) return "Limite di richieste o credito esaurito sull'account API. Riprova tra poco o controlla la fatturazione.";
      if (status >= 500) return "Il servizio AI non risponde in questo momento. Riprova tra qualche minuto.";
      return msg || `Errore ${status}`;
    }

    async function aiFetch(url, options, timeoutMs = 90000) {
      const ctrl = new AbortController();
      const t = setTimeout(() => ctrl.abort(), timeoutMs);
      try {
        const res = await fetch(url, { ...options, signal: ctrl.signal });
        let data = null;
        try { data = await res.json(); } catch (e) {}
        if (!res.ok) {
          const msg = data && (data.error?.message || data.error?.type || data.message);
          const err = new Error(friendlyAiError(res.status, msg));
          err.status = res.status;
          throw err;
        }
        return data;
      } catch (err) {
        if (err.name === "AbortError") throw new Error("La richiesta ha impiegato troppo tempo. Riprova.");
        if (err instanceof TypeError) throw new Error("Impossibile raggiungere il servizio AI: controlla la connessione a internet.");
        throw err;
      } finally {
        clearTimeout(t);
      }
    }

    function extractJson(text) {
      if (!text) throw new Error("Risposta vuota dal modello.");
      try { return JSON.parse(text); } catch (e) {}
      const a = text.indexOf("{"), b = text.lastIndexOf("}");
      if (a >= 0 && b > a) return JSON.parse(text.slice(a, b + 1));
      throw new Error("La risposta del modello non è in un formato leggibile. Riprova.");
    }

    async function callAi({ system, user, schema, schemaName, image = null }) {
      const s = loadAiSettings();
      const a = aiActive(s);
      if (!a.key || !a.model) throw new Error("Configura prima chiave e modello nelle impostazioni AI.");

      if (s.provider === "bedrock") {
        if (image) throw new Error("Con Bedrock l'analisi delle foto non è ancora attiva: scegli OpenAI o Claude nelle impostazioni AI.");
        const data = await aiFetch("api/ai.php", {
          method: "POST",
          headers: { "Content-Type": "application/json", "X-CSRF": document.querySelector('meta[name="csrf"]')?.content || "" },
          body: JSON.stringify({ system: `${system}\n\nRispondi SOLO con un oggetto JSON valido, senza testo prima o dopo, conforme a questo JSON Schema:\n${JSON.stringify(schema)}`, user })
        }, 120000);
        return extractJson(data.text);
      }

      if (s.provider === "openai") {
        const headers = { "Content-Type": "application/json", Authorization: `Bearer ${a.key}` };
        try {
          const data = await aiFetch("https://api.openai.com/v1/responses", {
            method: "POST",
            headers,
            body: JSON.stringify({
              model: a.model,
              instructions: system,
              input: image ? [{ role: "user", content: [{ type: "input_text", text: user }, { type: "input_image", image_url: image }] }] : user,
              text: { format: { type: "json_schema", name: schemaName, schema, strict: true } }
            })
          });
          let text = data.output_text;
          if (!text && Array.isArray(data.output)) {
            text = data.output
              .filter((o) => o.type === "message")
              .flatMap((o) => o.content || [])
              .filter((c) => c.type === "output_text")
              .map((c) => c.text)
              .join("");
          }
          return extractJson(text);
        } catch (err) {
          if (err.status !== 404 && err.status !== 400) throw err;
          // Ripiego: Chat Completions
          const data = await aiFetch("https://api.openai.com/v1/chat/completions", {
            method: "POST",
            headers,
            body: JSON.stringify({
              model: a.model,
              messages: [
                { role: "system", content: system },
                { role: "user", content: image ? [{ type: "text", text: user }, { type: "image_url", image_url: { url: image } }] : user }
              ],
              response_format: { type: "json_schema", json_schema: { name: schemaName, schema, strict: true } }
            })
          });
          return extractJson(data.choices?.[0]?.message?.content);
        }
      }

      const data = await aiFetch("https://api.anthropic.com/v1/messages", {
        method: "POST",
        headers: {
          "content-type": "application/json",
          "x-api-key": a.key,
          "anthropic-version": "2023-06-01",
          "anthropic-dangerous-direct-browser-access": "true"
        },
        body: JSON.stringify({
          model: a.model,
          max_tokens: 4096,
          system: `${system}\n\nRispondi SOLO con un oggetto JSON valido, senza testo prima o dopo, conforme a questo JSON Schema:\n${JSON.stringify(schema)}`,
          messages: [{ role: "user", content: image ? [{ type: "image", source: { type: "base64", media_type: "image/jpeg", data: image.split(",")[1] } }, { type: "text", text: user }] : user }]
        })
      });
      const text = (data.content || []).filter((c) => c.type === "text").map((c) => c.text).join("");
      return extractJson(text);
    }

    async function aiListModels(provider, key) {
      if (provider === "openai") {
        const data = await aiFetch("https://api.openai.com/v1/models", { headers: { Authorization: `Bearer ${key}` } }, 30000);
        const skip = /(audio|realtime|tts|transcribe|image|dall|whisper|embedding|moderation|search|codex|cyber|instruct|davinci|babbage)/i;
        return (data.data || [])
          .filter((m) => /^(gpt|o\d|chatgpt)/i.test(m.id) && !skip.test(m.id))
          .sort((x, y) => (y.created || 0) - (x.created || 0))
          .map((m) => m.id);
      }
      const data = await aiFetch(
        "https://api.anthropic.com/v1/models?limit=100",
        { headers: { "x-api-key": key, "anthropic-version": "2023-06-01", "anthropic-dangerous-direct-browser-access": "true" } },
        30000
      );
      return (data.data || []).map((m) => m.id);
    }

    function pickDefaultModel(provider, ids) {
      if (!ids.length) return "";
      if (provider === "openai") {
        return ids.find((id) => /terra/i.test(id)) || ids.find((id) => /luna/i.test(id)) || ids[0];
      }
      return ids.find((id) => /haiku/i.test(id)) || ids[0];
    }

    function aiSpinnerHtml(text) {
      return `<div class="ai-loading"><span class="ai-spinner" aria-hidden="true"></span>${escapeHtml(text)}</div>`;
    }
    function aiErrorHtml(msg) {
      return `<div class="ai-error">${escapeHtml(msg)}</div>`;
    }

    /* ---------- Impostazioni ---------- */
    function openAiSettingsModal(afterSave = null) {
      const saved = loadAiSettings();
      const work = { ...saved };

      openModal({
        title: "Assistente AI — impostazioni",
        bodyHtml: `
          <div class="form-field">
            <label class="form-label" for="aiProvider">Servizio</label>
            <select id="aiProvider" class="select">
              <option value="bedrock" ${work.provider === "bedrock" ? "selected" : ""}>Amazon Bedrock (predefinito, chiave sul server)</option>
              <option value="openai" ${work.provider === "openai" ? "selected" : ""}>OpenAI (ChatGPT)</option>
              <option value="anthropic" ${work.provider === "anthropic" ? "selected" : ""}>Anthropic (Claude)</option>
            </select>
          </div>
          <div class="form-field">
            <label class="form-label" for="aiKey">Chiave API</label>
            <div style="display:flex; gap:8px;">
              <input type="password" id="aiKey" class="input" style="flex:1;" autocomplete="off" spellcheck="false" placeholder="Incolla qui la chiave" />
              <button type="button" class="btn btn-ghost btn-sm" id="aiKeyShowBtn">Mostra</button>
            </div>
          </div>
          <div class="form-field">
            <label class="form-label" for="aiModel">Modello</label>
            <div style="display:flex; gap:8px;">
              <input type="text" id="aiModel" class="input" style="flex:1;" list="aiModelList" spellcheck="false" placeholder="Premi “Carica modelli”" />
              <button type="button" class="btn btn-secondary btn-sm" id="aiLoadModelsBtn">Carica modelli</button>
            </div>
            <datalist id="aiModelList"></datalist>
            <span class="form-hint">Consigliato: <strong>gpt-6.1-terra</strong> (legge anche le foto, costo medio). Per grandi volumi di solo testo, <strong>gpt-6-luna</strong> costa meno.</span>
          </div>
          <label class="check-row">
            <input type="checkbox" id="aiSendNotes" ${work.sendNotes ? "checked" : ""} />
            <span>Invia anche le note dei task (accorciate) per il "Piano di oggi"</span>
          </label>
          <div class="ai-note">
            🔒 La chiave resta solo in questo browser: non finisce nei file salvati o esportati.
            Usa una chiave dedicata con un limite di spesa basso. I testi che invii all'AI escono dal computer:
            evita dati personali di clienti.
          </div>
          <div id="aiSettingsStatus"></div>
        `,
        footerHtml: `
          <button type="button" class="btn btn-danger-soft btn-sm" id="aiRemoveKeyBtn" style="margin-right:auto;">Rimuovi chiave</button>
          <button type="button" class="btn btn-ghost btn-sm" id="cancelModalBtn">Annulla</button>
          <button type="button" class="btn btn-primary btn-sm" id="aiSaveBtn">Salva e verifica</button>
        `
      });

      const $ = (id) => document.getElementById(id);
      const status = $("aiSettingsStatus");
      const fill = () => {
        $("aiKey").value = work.provider === "openai" ? work.openaiKey : work.anthropicKey;
        $("aiModel").value = work.provider === "openai" ? work.openaiModel : work.anthropicModel;
        $("aiModelList").innerHTML = (work.provider === "anthropic" ? ["claude-haiku-5-5", "claude-sonnet-5-5", "claude-opus-5-5"] : [])
          .map((m) => `<option value="${escapeHtml(m)}"></option>`)
          .join("");
      };
      const collect = () => {
        const k = $("aiKey").value.trim();
        const m = $("aiModel").value.trim();
        if (work.provider === "openai") { work.openaiKey = k; work.openaiModel = m; }
        else { work.anthropicKey = k; work.anthropicModel = m; }
        work.sendNotes = $("aiSendNotes").checked;
      };
      fill();

      $("aiProvider").addEventListener("change", (e) => {
        collect();
        work.provider = e.target.value;
        status.innerHTML = "";
        fill();
      });
      $("aiKeyShowBtn").addEventListener("click", () => {
        const inp = $("aiKey");
        inp.type = inp.type === "password" ? "text" : "password";
        $("aiKeyShowBtn").textContent = inp.type === "password" ? "Mostra" : "Nascondi";
      });

      const loadModels = async () => {
        collect();
        const key = work.provider === "openai" ? work.openaiKey : work.anthropicKey;
        if (!key) { status.innerHTML = aiErrorHtml("Inserisci prima la chiave API."); return null; }
        status.innerHTML = aiSpinnerHtml("Verifico la chiave e carico i modelli…");
        try {
          const ids = await aiListModels(work.provider, key);
          $("aiModelList").innerHTML = ids.map((m) => `<option value="${escapeHtml(m)}"></option>`).join("");
          if (!$("aiModel").value.trim()) $("aiModel").value = pickDefaultModel(work.provider, ids);
          collect();
          status.innerHTML = `<div class="ai-ok">✓ Chiave valida — ${ids.length} modelli disponibili.</div>`;
          return ids;
        } catch (err) {
          status.innerHTML = aiErrorHtml(err.message);
          return null;
        }
      };
      $("aiLoadModelsBtn").addEventListener("click", loadModels);

      $("cancelModalBtn").addEventListener("click", closeModal);
      $("aiRemoveKeyBtn").addEventListener("click", () => {
        if (work.provider === "openai") work.openaiKey = ""; else work.anthropicKey = "";
        saveAiSettings({ ...loadAiSettings(), openaiKey: work.provider === "openai" ? "" : loadAiSettings().openaiKey, anthropicKey: work.provider === "anthropic" ? "" : loadAiSettings().anthropicKey });
        fill();
        status.innerHTML = `<div class="ai-ok">Chiave rimossa da questo browser.</div>`;
      });
      $("aiSaveBtn").addEventListener("click", async () => {
        collect();
        const ids = await loadModels();
        if (!ids) return;
        saveAiSettings(work);
        closeModal();
        showToast(`Assistente AI pronto (${aiActive(work).label} · ${aiActive(work).model})`, "✨");
        if (typeof afterSave === "function") afterSave();
      });
    }

    function requireAi(next) {
      if (aiIsReady()) return next();
      openAiSettingsModal(next);
    }

    /* ---------- Aggiungi con AI ---------- */
    const AI_TASKS_SCHEMA = {
      type: "object",
      additionalProperties: false,
      required: ["tasks"],
      properties: {
        tasks: {
          type: "array",
          items: {
            type: "object",
            additionalProperties: false,
            required: ["title", "notes", "priority", "dueDate", "tags"],
            properties: {
              title: { type: "string" },
              notes: { type: "string" },
              priority: { type: "string", enum: ["high", "medium", "low"] },
              dueDate: { type: "string", description: "Data in formato YYYY-MM-DD, oppure stringa vuota" },
              tags: { type: "array", items: { type: "string" } }
            }
          }
        }
      }
    };

    function openAiAddModal(prefill = "") {
      requireAi(() => showAiAddInput(prefill));
    }

    function showAiAddInput(prefill = "") {
      const flow = ++aiFlowId;
      openModal({
        title: "✨ Aggiungi con AI",
        bodyHtml: `
          <p class="form-hint" style="margin:0;">
            Scrivi una frase (“chiamare Nicola venerdì per i preventivi, urgente”) oppure incolla un testo lungo:
            email, appunti, elenchi. L'AI propone i task e tu confermi prima che vengano aggiunti.
          </p>
          <textarea id="aiAddText" class="textarea" rows="9" placeholder="Scrivi o incolla qui…">${escapeHtml(prefill)}</textarea>
          <div id="aiAddStatus"></div>
        `,
        footerHtml: `
          <span class="form-hint" style="margin-right:auto;">Ctrl/⌘ + Invio per analizzare</span>
          <button type="button" class="btn btn-ghost btn-sm" id="cancelModalBtn">Annulla</button>
          <button type="button" class="btn btn-primary btn-sm" id="aiAnalyzeBtn">${'<svg class="ic" aria-hidden="true"><use href="#i-sparkle"></use></svg>'} Analizza</button>
        `
      });
      const ta = document.getElementById("aiAddText");
      ta.focus();
      ta.setSelectionRange(ta.value.length, ta.value.length);
      document.getElementById("cancelModalBtn").addEventListener("click", closeModal);

      const run = async () => {
        const text = ta.value.trim();
        if (!text) { ta.focus(); return; }
        const btn = document.getElementById("aiAnalyzeBtn");
        btn.disabled = true;
        document.getElementById("aiAddStatus").innerHTML = aiSpinnerHtml("Sto leggendo il testo e preparo i task…");
        const tagNames = state.tags.map((t) => t.name);
        const system = [
          "Sei un assistente che trasforma testo libero in task per una todo list personale di lavoro, in italiano.",
          `Oggi è ${todayLabel()} (${todayIso()}), fuso orario Europe/Rome.`,
          "Regole:",
          "- Estrai solo azioni concrete. Se il testo descrive un solo compito, restituisci un solo task.",
          "- title: breve e chiaro (max ~80 caratteri), che inizi con un verbo o un nome dell'iniziativa. Mantieni eventuali codici o numerazioni presenti nel testo.",
          "- notes: contesto utile (cifre, motivazioni, sotto-punti, cose da decidere) in elenco con '• ' a inizio riga. Stringa vuota se non c'è nulla da aggiungere. Non inventare informazioni.",
          "- priority: rispetta priorità o sezioni indicate nel testo. Altrimenti 'high' se urgente/importante/con scadenza vicina, 'low' se lungo termine o 'quando c'è tempo', altrimenti 'medium'.",
          "- dueDate: solo se il testo indica una data o un riferimento temporale (domani, venerdì, entro fine mese: calcola la data). Altrimenti stringa vuota.",
          `- tags: da 0 a 3 tag scelti SOLO tra questi esistenti: ${JSON.stringify(tagNames)}. Non crearne di nuovi.`
        ].join("\n");
        try {
          const out = await callAi({ system, user: text, schema: AI_TASKS_SCHEMA, schemaName: "task_list" });
          if (flow !== aiFlowId) return;
          const tasks = Array.isArray(out.tasks) ? out.tasks.filter((t) => t && t.title) : [];
          if (!tasks.length) {
            document.getElementById("aiAddStatus").innerHTML = aiErrorHtml("Non ho trovato azioni da trasformare in task. Prova a riformulare.");
            btn.disabled = false;
            return;
          }
          showAiAddPreview(tasks, text);
        } catch (err) {
          if (flow !== aiFlowId) return;
          document.getElementById("aiAddStatus").innerHTML = aiErrorHtml(err.message);
          btn.disabled = false;
        }
      };
      document.getElementById("aiAnalyzeBtn").addEventListener("click", run);
      ta.addEventListener("keydown", (e) => {
        if (e.key === "Enter" && (e.metaKey || e.ctrlKey)) { e.preventDefault(); run(); }
      });
    }

    function showAiAddPreview(proposals, originalText) {
      const tagByName = new Map(state.tags.map((t) => [String(t.name).toLowerCase(), t]));
      const lists = state.lists.filter((l) => !l.archived);
      const current = getActiveList();
      const validDate = (d) => (/^\d{4}-\d{2}-\d{2}$/.test(d || "") ? d : "");

      const rows = proposals
        .map((p, i) => {
          const tagIds = (p.tags || []).map((n) => tagByName.get(String(n).toLowerCase())).filter(Boolean).map((t) => t.id);
          const prio = ["high", "medium", "low"].includes(p.priority) ? p.priority : "medium";
          return `
            <div class="ai-row" data-row="${i}">
              <input type="checkbox" class="ai-row-check" checked aria-label="Includi questo task" />
              <div class="ai-row-body">
                <input type="text" class="input ai-row-title" value="${escapeHtml(p.title)}" />
                <div class="ai-row-meta">
                  <select class="select ai-row-prio" aria-label="Priorità">
                    <option value="high" ${prio === "high" ? "selected" : ""}>🔴 Alta</option>
                    <option value="medium" ${prio === "medium" ? "selected" : ""}>🟡 Media</option>
                    <option value="low" ${prio === "low" ? "selected" : ""}>🟢 Bassa</option>
                  </select>
                  <input type="date" class="input ai-row-due" value="${escapeHtml(validDate(p.dueDate))}" aria-label="Scadenza" />
                  <div class="tags-selector">
                    ${state.tags
                      .map((t) => {
                        const on = tagIds.includes(t.id);
                        return `<button type="button" class="tag-pill selectable ${on ? "selected" : ""}" data-ai-tag="${escapeHtml(t.id)}"
                          style="background:${hexToRgba(t.color, 0.16)}; color:${escapeHtml(t.color)}; border-color:${hexToRgba(t.color, 0.4)};">#${escapeHtml(t.name)}</button>`;
                      })
                      .join("")}
                  </div>
                </div>
                <textarea class="textarea ai-row-notes" rows="${Math.min(6, Math.max(2, (p.notes || "").split("\n").length))}" placeholder="Note (opzionali)">${escapeHtml(p.notes || "")}</textarea>
              </div>
            </div>`;
        })
        .join("");

      openModal({
        title: `✨ ${proposals.length} task proposti`,
        bodyHtml: `
          <div class="form-field">
            <label class="form-label" for="aiTargetList">Aggiungi nella lista</label>
            <select id="aiTargetList" class="select">
              ${lists.map((l) => `<option value="${escapeHtml(l.id)}" ${current && l.id === current.id ? "selected" : ""}>${escapeHtml(l.emoji || "📌")} ${escapeHtml(l.name)}</option>`).join("")}
            </select>
          </div>
          <p class="form-hint" style="margin:0;">Controlla e correggi: togli la spunta a quelli che non vuoi. I tag si attivano con un clic.</p>
          <div class="ai-rows">${rows}</div>
        `,
        footerHtml: `
          <button type="button" class="btn btn-ghost btn-sm" id="aiBackBtn" style="margin-right:auto;">← Modifica testo</button>
          <button type="button" class="btn btn-ghost btn-sm" id="cancelModalBtn">Annulla</button>
          <button type="button" class="btn btn-primary btn-sm" id="aiConfirmAddBtn">Aggiungi ${proposals.length} task</button>
        `
      });
      document.querySelector(".modal-card").classList.add("wide");

      const body = document.getElementById("modalBody");
      const updateCount = () => {
        const n = body.querySelectorAll(".ai-row-check:checked").length;
        const b = document.getElementById("aiConfirmAddBtn");
        b.textContent = n === 1 ? "Aggiungi 1 task" : `Aggiungi ${n} task`;
        b.disabled = n === 0;
        body.querySelectorAll(".ai-row").forEach((r) => r.classList.toggle("off", !r.querySelector(".ai-row-check").checked));
      };
      body.querySelectorAll(".ai-row-check").forEach((c) => c.addEventListener("change", updateCount));
      body.querySelectorAll("[data-ai-tag]").forEach((b) => b.addEventListener("click", () => b.classList.toggle("selected")));

      document.getElementById("cancelModalBtn").addEventListener("click", closeModal);
      document.getElementById("aiBackBtn").addEventListener("click", () => showAiAddInput(originalText));
      document.getElementById("aiConfirmAddBtn").addEventListener("click", () => {
        const listId = document.getElementById("aiTargetList").value;
        const now = new Date().toISOString();
        const created = [];
        body.querySelectorAll(".ai-row").forEach((r) => {
          if (!r.querySelector(".ai-row-check").checked) return;
          const title = r.querySelector(".ai-row-title").value.trim();
          if (!title) return;
          created.push({
            id: uid("task"),
            listId,
            title,
            notes: r.querySelector(".ai-row-notes").value.trim(),
            priority: r.querySelector(".ai-row-prio").value,
            dueDate: r.querySelector(".ai-row-due").value,
            tagIds: [...r.querySelectorAll("[data-ai-tag].selected")].map((b) => b.dataset.aiTag),
            remindAt: "",
            notifiedFor: "",
            recurrence: "none",
            checklist: [],
            completed: false,
            archived: false,
            createdAt: now
          });
        });
        if (!created.length) return;
        state.tasks.unshift(...created);
        uiState.activeListId = listId;
        uiState.archiveView = false;
        persistLocal();
        closeModal();
        document.getElementById("newTaskText").value = "";
        renderAll();
        showToast(created.length === 1 ? "Task aggiunto" : `${created.length} task aggiunti`, "✨");
      });
    }

    /* ---------- Piano di oggi ---------- */
    const AI_PLAN_SCHEMA = {
      type: "object",
      additionalProperties: false,
      required: ["summary", "days", "watchOut"],
      properties: {
        summary: { type: "string" },
        days: {
          type: "array",
          items: {
            type: "object",
            additionalProperties: false,
            required: ["date", "focus", "items"],
            properties: {
              date: { type: "string", description: "Data YYYY-MM-DD tra quelle disponibili" },
              focus: { type: "string" },
              items: {
                type: "array",
                items: {
                  type: "object",
                  additionalProperties: false,
                  required: ["taskId", "reason", "firstStep"],
                  properties: {
                    taskId: { type: "string" },
                    reason: { type: "string" },
                    firstStep: { type: "string" }
                  }
                }
              }
            }
          }
        },
        watchOut: { type: "array", items: { type: "string" } }
      }
    };

    function openAiPlanModal() {
      openModal({
        title: "✨ Piano AI",
        bodyHtml: `
          <p class="form-hint" style="margin:0 0 12px;">Per quanto tempo vuoi pianificare?</p>
          <div class="plan-horizon">
            <button type="button" class="btn btn-secondary" data-horizon="1">Oggi</button>
            <button type="button" class="btn btn-secondary" data-horizon="7">Prossimi 7 giorni</button>
            <button type="button" class="btn btn-secondary" data-horizon="15">Prossimi 15 giorni</button>
          </div>`,
        footerHtml: `<button type="button" class="btn btn-ghost btn-sm" id="cancelModalBtn">Chiudi</button>`
      });
      document.getElementById("cancelModalBtn").addEventListener("click", closeModal);
      document.querySelectorAll("[data-horizon]").forEach((b) => {
        b.addEventListener("click", () => {
          const days = Number(b.dataset.horizon);
          requireAi(() => runAiPlan(days));
        });
      });
    }

    async function runAiPlan(horizon = 1) {
      const flow = ++aiFlowId;
      const s = loadAiSettings();
      const days = Math.max(1, Math.min(15, Number(horizon) || 1));
      const today = todayIso();
      const dayList = Array.from({ length: days }, (_, i) => isoFromDayNum(dayNum(today) + i));
      const lastDay = dayList[dayList.length - 1];
      const weekdayOf = (iso) => parseIsoDate(iso).toLocaleDateString("it-IT", { weekday: "long" });
      const activeListIds = new Set(state.lists.filter((l) => !l.archived).map((l) => l.id));
      const listName = (id) => (state.lists.find((l) => l.id === id) || {}).name || "";
      const open = state.tasks.filter((t) => !t.archived && !t.completed && activeListIds.has(t.listId));

      if (!open.length) {
        showToast("Non ci sono task aperti da pianificare", "🎉");
        return;
      }

      const prioRank = { high: 0, medium: 1, low: 2 };
      const payload = open
        .slice()
        .sort(
          (a, b) =>
            (a.dueDate || "9999-12-31").localeCompare(b.dueDate || "9999-12-31") ||
            (prioRank[a.priority] ?? 1) - (prioRank[b.priority] ?? 1)
        )
        .slice(0, 150)
        .map((t) => ({
          id: t.id,
          lista: listName(t.listId),
          titolo: t.title,
          priorita: t.priority,
          scadenza: t.dueDate || "",
          promemoria: t.remindAt || "",
          tag: (t.tagIds || []).map((id) => getTagById(id)?.name).filter(Boolean),
          ...(s.sendNotes && t.notes ? { note: String(t.notes).slice(0, 300) } : {})
        }));

      openModal({
        title: days === 1 ? "✨ Piano di oggi" : `✨ Piano per ${days} giorni`,
        bodyHtml: aiSpinnerHtml(`Analizzo ${payload.length} task aperti…`),
        footerHtml: `<button type="button" class="btn btn-ghost btn-sm" id="cancelModalBtn">Chiudi</button>`
      });
      document.getElementById("cancelModalBtn").addEventListener("click", closeModal);

      const system = [
        "Sei un assistente di produttività. Ricevi l'elenco dei task aperti di una persona che lavora come IT manager in un'azienda di formazione.",
        `Oggi è ${todayLabel()} (${today}), fuso orario Europe/Rome.`,
        days === 1
          ? `Proponi un piano per OGGI (${today}): da 3 a 6 task, nell'ordine in cui affrontarli. Usa un solo giorno: ${today}.`
          : `Proponi un piano per i prossimi ${days} giorni, dal ${today} al ${lastDay}. Giorni disponibili: ${dayList.map((d) => `${d} (${weekdayOf(d)})`).join(", ")}.`,
        days === 1 ? "" : "Per ogni giorno proponi 2-5 task. Nel fine settimana carico più leggero. Usa solo i giorni elencati. Ogni task compare una sola volta nel piano.",
        "Un task con scadenza va pianificato in un giorno uguale o precedente alla scadenza. Se la scadenza è già passata, pianificalo nel primo giorno disponibile.",
        "Criteri: prima scaduti e scadenze vicine, poi priorità alta, poi quick win che sbloccano altro. Evita giornate piene di soli progetti lunghi.",
        "Per ogni task: taskId esattamente come fornito; reason = perché in quel giorno, in una frase; firstStep = primo passo concreto da 15-30 minuti.",
        "Per ogni giorno: focus = una frase sul tema del giorno. summary: 1-2 frasi sul piano complessivo. watchOut: massimo 3 avvisi brevi; array vuoto se non serve.",
        "Non inventare task. Scrivi in italiano, tono diretto."
      ]
        .filter(Boolean)
        .join("\n");

      try {
        const out = await callAi({ system, user: JSON.stringify(payload), schema: AI_PLAN_SCHEMA, schemaName: "task_plan" });
        if (flow !== aiFlowId) return;
        const byId = new Map(state.tasks.map((t) => [t.id, t]));
        const allowed = new Set(dayList);
        const seen = new Set();
        const planDays = [];
        (out.days || []).forEach((d) => {
          if (!allowed.has(d.date)) return;
          const items = (d.items || []).filter((i) => {
            if (!byId.has(i.taskId) || seen.has(i.taskId)) return false;
            seen.add(i.taskId);
            return true;
          });
          if (items.length) planDays.push({ date: d.date, focus: d.focus || "", items });
        });
        planDays.sort((a, b) => a.date.localeCompare(b.date));
        renderAiPlan(out, planDays, byId, days);
      } catch (err) {
        if (flow !== aiFlowId) return;
        document.getElementById("modalBody").innerHTML = aiErrorHtml(err.message);
        document.getElementById("modalFooter").innerHTML = `
          <button type="button" class="btn btn-ghost btn-sm" id="cancelModalBtn">Chiudi</button>
          <button type="button" class="btn btn-primary btn-sm" id="aiRetryBtn">Riprova</button>`;
        document.getElementById("cancelModalBtn").addEventListener("click", closeModal);
        document.getElementById("aiRetryBtn").addEventListener("click", () => runAiPlan(days));
      }
    }

    function renderAiPlan(out, planDays, byId, horizon) {
      const listName = (id) => (state.lists.find((l) => l.id === id) || {}).name || "";
      const itemHtml = (it, idx) => {
        const t = byId.get(it.taskId);
        const due = getDueStatus(t.dueDate, t.completed);
        return `
          <div class="ai-plan-item ${t.completed ? "done" : ""}" data-plan-task="${escapeHtml(t.id)}">
            <span class="ai-plan-num">${idx + 1}</span>
            <div class="ai-plan-body">
              <div class="ai-plan-title">${escapeHtml(t.title)}</div>
              <div class="ai-plan-meta">${escapeHtml(listName(t.listId))}${due ? ` · <span class="due-badge ${due.cls}">${escapeHtml(due.label)}</span>` : ""}</div>
              <div class="ai-plan-reason">${escapeHtml(it.reason)}</div>
              <div class="ai-plan-step"><strong>Primo passo:</strong> ${escapeHtml(it.firstStep)}</div>
            </div>
            <div class="ai-plan-actions">
              <button type="button" class="btn btn-secondary btn-sm" data-plan-done="${escapeHtml(t.id)}">${t.completed ? "Fatto ✓" : "Segna fatto"}</button>
              <button type="button" class="btn btn-ghost btn-sm" data-plan-open="${escapeHtml(t.id)}">Apri</button>
            </div>
          </div>`;
      };

      const dayBlocks = planDays.map(
        (d) => `
        <div class="ai-plan-day">
          <h4 class="ai-plan-day-title">${escapeHtml(parseIsoDate(d.date).toLocaleDateString("it-IT", { weekday: "long", day: "numeric", month: "long" }))}</h4>
          ${d.focus ? `<p class="form-hint" style="margin:0 0 6px;">${escapeHtml(d.focus)}</p>` : ""}
          <div class="ai-plan-list">${(() => {
            let n = 0;
            return d.items.map((it) => itemHtml(it, n++)).join("");
          })()}</div>
        </div>`
      );

      document.getElementById("modalBody").innerHTML = `
        ${out.summary ? `<p class="ai-plan-summary">${escapeHtml(out.summary)}</p>` : ""}
        ${(out.watchOut || []).length ? `<div class="ai-watch">${out.watchOut.map((w) => `<div>⚠️ ${escapeHtml(w)}</div>`).join("")}</div>` : ""}
        ${dayBlocks.length ? dayBlocks.join("") : aiErrorHtml("Il modello non ha restituito task validi. Riprova.")}
      `;
      document.getElementById("modalFooter").innerHTML = `
        <button type="button" class="btn btn-ghost btn-sm" id="aiRetryBtn" style="margin-right:auto;">Rigenera</button>
        <button type="button" class="btn btn-secondary btn-sm" id="aiPlanDueBtn" title="Imposta la scadenza ai task del piano, così compaiono nel giorno pianificato">Assegna le date del piano</button>
        <button type="button" class="btn btn-primary btn-sm" id="cancelModalBtn">Chiudi</button>`;
      document.querySelector(".modal-card").classList.add("wide");

      document.getElementById("cancelModalBtn").addEventListener("click", closeModal);
      document.getElementById("aiRetryBtn").addEventListener("click", () => runAiPlan(horizon));
      document.getElementById("aiPlanDueBtn").addEventListener("click", () => {
        let n = 0;
        planDays.forEach((d) =>
          d.items.forEach((it) => {
            const t = byId.get(it.taskId);
            if (t && !t.completed && (!t.dueDate || t.dueDate > d.date)) {
              t.dueDate = d.date;
              n++;
            }
          })
        );
        persistLocal();
        renderAll();
        showToast(n ? `${n} task datati secondo il piano` : "Erano già tutti in scadenza", "📅");
      });
      document.querySelectorAll("[data-plan-done]").forEach((b) =>
        b.addEventListener("click", () => {
          const id = b.dataset.planDone;
          toggleTaskCompleted(id);
          const t = byId.get(id);
          b.textContent = t && t.completed ? "Fatto ✓" : "Segna fatto";
          b.closest(".ai-plan-item").classList.toggle("done", !!(t && t.completed));
        })
      );
      document.querySelectorAll("[data-plan-open]").forEach((b) =>
        b.addEventListener("click", () => {
          const t = byId.get(b.dataset.planOpen);
          if (!t) return;
          uiState.activeListId = t.listId;
          uiState.archiveView = false;
          renderAll();
          openEditTaskModal(t.id);
        })
      );
    }

    function bindAiEvents() {
      document.getElementById("openAiSettingsBtn")?.addEventListener("click", () => openAiSettingsModal());
      document.getElementById("aiAddBtn").addEventListener("click", () => openAiAddModal(document.getElementById("newTaskText").value));
      document.getElementById("aiPlanBtn").addEventListener("click", openAiPlanModal);
      document.getElementById("aiPhotoBtn").addEventListener("click", () => document.getElementById("photoInput").click());
      document.getElementById("photoInput").addEventListener("change", (e) => {
        const file = e.target.files && e.target.files[0];
        e.target.value = "";
        if (!file) return;
        if (!aiIsReady()) {
          openAiSettingsModal(() => processPhoto(file));
          return;
        }
        processPhoto(file);
      });
      document.getElementById("newTaskText").addEventListener("keydown", (e) => {
        if (e.key === "Enter" && (e.metaKey || e.ctrlKey)) {
          e.preventDefault();
          openAiAddModal(e.target.value);
        }
      });
      // La finestra torna alla larghezza normale quando si chiude
      new MutationObserver(() => {
        if (!document.getElementById("modalBackdrop").classList.contains("open")) {
          document.querySelector(".modal-card").classList.remove("wide");
          aiFlowId++;
        }
      }).observe(document.getElementById("modalBackdrop"), { attributes: true, attributeFilter: ["class"] });
    }

    function initUxHelpers() {
      // Chiude i menu ⋯ cliccando fuori o dopo aver scelto una voce
      document.addEventListener("click", (e) => {
        document.querySelectorAll("details.menu[open]").forEach((m) => {
          if (!m.contains(e.target) || e.target.closest(".menu-item")) m.open = false;
        });
      });
      // Scorciatoie: N = nuovo task, / = cerca, ⌘/Ctrl+Z = annulla, Esc chiude i menu
      document.addEventListener("keydown", (e) => {
        if (e.key === "Escape") document.querySelectorAll("details.menu[open]").forEach((m) => (m.open = false));
        const tag = (e.target.tagName || "").toLowerCase();
        const editing = tag === "input" || tag === "textarea" || tag === "select" || e.target.isContentEditable;
        const modalOpen = document.getElementById("modalBackdrop").classList.contains("open");
        if ((e.metaKey || e.ctrlKey) && !e.shiftKey && !e.altKey && e.key.toLowerCase() === "z") {
          if (!editing && !modalOpen) {
            e.preventDefault();
            undoLastChange();
          }
          return;
        }
        if (editing || e.metaKey || e.ctrlKey || e.altKey || modalOpen) return;
        if (e.key === "n" || e.key === "N") {
          const el = document.getElementById("newTaskText");
          if (el && el.offsetParent) { e.preventDefault(); el.focus(); }
        } else if (e.key === "/") {
          const el = document.getElementById("searchTasksInput");
          if (el && el.offsetParent) { e.preventDefault(); el.focus(); }
        }
      });
    }

    /* =========================================================================
       DATE, NORMALIZZAZIONE DATI, PROMEMORIA, RICORRENZE
       ========================================================================= */
    const RECUR_LABELS = { none: "Nessuna", weekly: "Settimanale", monthly: "Mensile", yearly: "Annuale" };
    const PRIORITIES = ["high", "medium", "low"];
    const PRIO_LABEL = { high: "Alta", medium: "Media", low: "Bassa" };
    const ISO_DATE_RE = /^\d{4}-\d{2}-\d{2}$/;
    const ISO_DATETIME_RE = /^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/;
    const pad2 = (n) => String(n).padStart(2, "0");

    function localIsoDateTime(d = new Date()) {
      return `${d.getFullYear()}-${pad2(d.getMonth() + 1)}-${pad2(d.getDate())}T${pad2(d.getHours())}:${pad2(d.getMinutes())}`;
    }

    function parseIsoDate(s) {
      const [y, m, d] = s.split("-").map(Number);
      return new Date(y, m - 1, d);
    }

    function formatIsoDate(d) {
      return `${d.getFullYear()}-${pad2(d.getMonth() + 1)}-${pad2(d.getDate())}`;
    }

    function formatShortDate(iso) {
      return parseIsoDate(iso).toLocaleDateString("it-IT", { day: "2-digit", month: "short" });
    }

    function shiftIsoDate(dateStr, recurrence) {
      const d = parseIsoDate(dateStr);
      if (recurrence === "weekly") d.setDate(d.getDate() + 7);
      else if (recurrence === "monthly") d.setMonth(d.getMonth() + 1);
      else if (recurrence === "yearly") d.setFullYear(d.getFullYear() + 1);
      return formatIsoDate(d);
    }

    function shiftIsoDateTime(dtStr, recurrence) {
      const [date, time] = dtStr.split("T");
      return `${shiftIsoDate(date, recurrence)}T${time}`;
    }

    function listNameOf(listId) {
      const l = state.lists.find((x) => x.id === listId);
      return l ? l.name : "";
    }

    function makeTask(fields) {
      return {
        id: uid("task"),
        notes: "",
        priority: "medium",
        dueDate: "",
        remindAt: "",
        notifiedFor: "",
        recurrence: "none",
        checklist: [],
        tagIds: [],
        completed: false,
        archived: false,
        createdAt: new Date().toISOString(),
        ...fields
      };
    }

    function parseChecklistText(text, prev = []) {
      return text
        .split("\n")
        .map((s) => s.trim())
        .filter(Boolean)
        .map((line) => {
          const old = prev.find((c) => c.text === line);
          return { text: line, done: old ? !!old.done : false };
        });
    }

    function normalizeData(parsed) {
      const now = new Date().toISOString();
      const tags = (Array.isArray(parsed.tags) ? parsed.tags : [])
        .filter((t) => t && typeof t.id === "string" && typeof t.name === "string")
        .map((t) => ({ id: t.id, name: t.name, color: typeof t.color === "string" ? t.color : "#6366f1" }));
      const lists = (Array.isArray(parsed.lists) ? parsed.lists : [])
        .filter((l) => l && typeof l.id === "string" && typeof l.name === "string")
        .map((l) => ({
          id: l.id,
          name: l.name,
          description: typeof l.description === "string" ? l.description : "",
          emoji: typeof l.emoji === "string" && l.emoji ? l.emoji : "📌",
          color: typeof l.color === "string" ? l.color : "#6366f1",
          archived: !!l.archived,
          createdAt: l.createdAt || now
        }));
      const listIds = new Set(lists.map((l) => l.id));
      const tagIds = new Set(tags.map((t) => t.id));
      const tasks = (Array.isArray(parsed.tasks) ? parsed.tasks : [])
        .filter((t) => t && typeof t.id === "string" && typeof t.title === "string" && listIds.has(t.listId))
        .map((t) => ({
          id: t.id,
          listId: t.listId,
          title: t.title.trim() || "(senza titolo)",
          notes: typeof t.notes === "string" ? t.notes : "",
          priority: PRIORITIES.includes(t.priority) ? t.priority : "medium",
          dueDate: ISO_DATE_RE.test(t.dueDate || "") ? t.dueDate : "",
          remindAt: ISO_DATETIME_RE.test(t.remindAt || "") ? t.remindAt : "",
          notifiedFor: typeof t.notifiedFor === "string" ? t.notifiedFor : "",
          recurrence: RECUR_LABELS[t.recurrence] ? t.recurrence : "none",
          checklist: (Array.isArray(t.checklist) ? t.checklist : [])
            .filter((c) => c && typeof c.text === "string")
            .map((c) => ({ text: c.text, done: !!c.done })),
          tagIds: (Array.isArray(t.tagIds) ? t.tagIds : []).filter((id) => tagIds.has(id)),
          completed: !!t.completed,
          completedAt: typeof t.completedAt === "string" ? t.completedAt : "",
          archived: !!t.archived,
          createdAt: t.createdAt || now
        }));
      return {
        version: 1,
        updatedAt: parsed.updatedAt || now,
        lastFileSavedAt: parsed.lastFileSavedAt || null,
        lastFileName: parsed.lastFileName || null,
        tags,
        lists,
        tasks,
        appliedPacks: Array.isArray(parsed.appliedPacks) ? parsed.appliedPacks : []
      };
    }

    function todayTasks() {
      const today = todayIso();
      const activeIds = new Set(state.lists.filter((l) => !l.archived).map((l) => l.id));
      return state.tasks.filter(
        (t) =>
          !t.archived &&
          !t.completed &&
          activeIds.has(t.listId) &&
          ((t.dueDate && t.dueDate <= today) || (t.remindAt && t.remindAt.slice(0, 10) <= today))
      );
    }

    function renderSmartViews() {
      const box = document.getElementById("smartViewsContainer");
      if (!box) return;
      const today = todayTasks();
      const overdueCount = today.filter((t) => t.dueDate && t.dueDate < todayIso()).length;
      const views = [
        { key: "today", icon: "📅", name: "Oggi", count: today.length, badge: overdueCount },
        { key: "calendar", icon: "📆", name: "Calendario", count: calendarEvents().length, badge: 0 },
        { key: "stats", icon: "📊", name: "Statistiche", count: statsData().week, badge: 0 }
      ];
      box.innerHTML = views
        .map(
          (v) => `
        <div class="list-item ${!uiState.archiveView && uiState.smartView === v.key ? "active" : ""}" role="listitem">
          <button type="button" class="list-select-btn" data-smart="${v.key}">
            <span class="list-emoji">${v.icon}</span>
            <span class="list-name">${v.name}</span>
          </button>
          ${v.badge ? `<span class="overdue-dot" title="${v.badge} scaduti">${v.badge}</span>` : ""}
          <span class="list-count" title="${v.key === "today" ? "Da seguire oggi" : "Eventi nel calendario"}">${v.count}</span>
        </div>`
        )
        .join("");
      box.querySelectorAll("[data-smart]").forEach((btn) => {
        btn.addEventListener("click", () => {
          uiState.smartView = btn.dataset.smart;
          uiState.todayDate = null;
          uiState.archiveView = false;
          closeMobileSidebar();
          renderAll();
        });
      });
    }

    function dayTasksFor(day) {
      const activeIds = new Set(state.lists.filter((l) => !l.archived).map((l) => l.id));
      return state.tasks.filter(
        (t) =>
          !t.archived &&
          activeIds.has(t.listId) &&
          (t.dueDate === day || (t.remindAt && t.remindAt.slice(0, 10) === day))
      );
    }

    function renderTodayBoard() {
      const day = uiState.todayDate || todayIso();
      const isToday = day === todayIso();
      const tasks = isToday ? todayTasks() : dayTasksFor(day);
      const byWhen = (a, b) => (a.remindAt || `${a.dueDate}T23:59`).localeCompare(b.remindAt || `${b.dueDate}T23:59`);
      const overdue = isToday ? tasks.filter((t) => t.dueDate && t.dueDate < day).sort(byWhen) : [];
      const dueNow = tasks.filter((t) => !overdue.includes(t)).sort(byWhen);
      const dayLabel = parseIsoDate(day).toLocaleDateString("it-IT", { weekday: "long", day: "numeric", month: "long", year: "numeric" });

      document.getElementById("boardHero").style.display = "flex";
      document.querySelector(".quick-add-card").style.display = "none";
      document.querySelector(".filter-bar").style.display = "none";
      document.getElementById("statsGrid").style.display = "none";
      document.querySelector(".progress-wrap").style.display = "none";

      const badge = document.getElementById("boardIconBadge");
      badge.textContent = "📅";
      badge.style.background = hexToRgba("#16a34a", 0.16);
      badge.style.borderColor = hexToRgba("#16a34a", 0.38);
      document.getElementById("boardTitle").innerHTML = isToday
        ? `<span>Oggi</span>`
        : `<span style="text-transform:capitalize;">${escapeHtml(dayLabel)}</span>`;
      document.getElementById("boardDesc").textContent = isToday
        ? `${tasks.length} da seguire tra scadenze e promemoria · ${todayLabel()}`
        : `${tasks.length} ${tasks.length === 1 ? "elemento pianificato" : "elementi pianificati"} per questo giorno`;

      uiState.commonTagIds = new Set();
      uiState.visibleTaskIds = tasks.map((t) => t.id);
      renderBulkBar();

      const nav = `
        <div class="day-nav">
          <button type="button" class="btn btn-secondary btn-sm" data-day-step="-1" aria-label="Giorno precedente">‹</button>
          <button type="button" class="btn btn-ghost btn-sm" data-day-step="0" ${isToday ? "disabled" : ""}>Oggi</button>
          <button type="button" class="btn btn-secondary btn-sm" data-day-step="1" aria-label="Giorno successivo">›</button>
          <span class="day-nav-spacer"></span>
          <button type="button" class="btn btn-ai btn-sm" data-day-email="1" title="Invia la lista di questo giorno per email">✉️ Invia per email</button>
        </div>`;

      const container = document.getElementById("tasksContainer");
      if (!tasks.length) {
        container.innerHTML = `
          ${nav}
          <div class="empty-state">
            <div class="empty-icon">🎉</div>
            <h3 class="empty-title">${isToday ? "Niente da fare per oggi" : "Niente in programma"}</h3>
            <p class="empty-desc">Nessuna scadenza o promemoria ${isToday ? "per oggi" : "per questo giorno"} nelle liste attive.</p>
          </div>`;
      } else {
        const groups = [
          { key: "today-late", title: "Scaduti", color: "var(--danger)", hint: "da recuperare per primi", tasks: overdue },
          { key: "today-now", title: isToday ? "Oggi" : "Pianificati", color: "var(--accent)", hint: "scadenze e promemoria", tasks: dueNow }
        ].filter((g) => g.tasks.length);
        renderGroups(container, groups, true);
        if (isToday) {
          container.insertAdjacentHTML("afterbegin", focusCardHtml(focusTasksRanked()));
        }
        container.insertAdjacentHTML("afterbegin", nav);
        container.querySelectorAll("[data-focus-open]").forEach((btn) => {
          btn.addEventListener("click", () => openEditTaskModal(btn.dataset.focusOpen));
        });
      }
      container.querySelectorAll("[data-day-step]").forEach((btn) => {
        btn.addEventListener("click", () => {
          const step = Number(btn.dataset.dayStep);
          uiState.todayDate = step === 0 ? null : isoFromDayNum(dayNum(day) + step);
          renderBoard();
        });
      });
      container.querySelector("[data-day-email]")?.addEventListener("click", () => sendDaySummaryEmail(day, tasks));
    }

    /* ---------- Email con Postmark (via proxy) ---------- */
    const EMAIL_KEY = "chrome_todo_hub_email_v1";

    function loadEmailSettings() {
      try {
        return JSON.parse(localStorage.getItem(EMAIL_KEY) || "{}") || {};
      } catch (e) {
        return {};
      }
    }

    async function sendEmail({ subject, text, html }) {
      const s = loadEmailSettings();
      const base = (localStorage.getItem(EXT_PROXY_KEY) || "").replace(/\/+$/, "");
      if (!base) throw new Error("imposta l'indirizzo del proxy in ⋯ → Email (Postmark)");
      if (!s.from || !s.to) throw new Error("imposta mittente e destinatario nelle impostazioni email");
      let res;
      try {
        res = await fetch(`${base}/postmark`, {
          method: "POST",
          headers: {
            "Content-Type": "application/json",
            Accept: "application/json",
            ...(s.token ? { "X-Postmark-Server-Token": s.token } : {})
          },
          body: JSON.stringify({
            From: s.from,
            To: s.to,
            Subject: subject,
            TextBody: text,
            HtmlBody: html,
            MessageStream: s.stream || "outbound"
          })
        });
      } catch (err) {
        throw new Error("proxy non raggiungibile (controlla indirizzo e Tailscale)");
      }
      const raw = await res.text();
      let data = {};
      try {
        data = JSON.parse(raw);
      } catch (e) {}
      if (!res.ok || data.ErrorCode) throw new Error(data.Message || raw || `errore ${res.status}`);
      return data;
    }

    function sendDaySummaryEmail(day, tasks) {
      if (!tasks.length) {
        showToast("Nessun task da inviare per questo giorno", "ℹ️");
        return;
      }
      const s = loadEmailSettings();
      if (!s.from || !s.to) {
        openEmailSettingsModal();
        return;
      }
      const dayLabel = parseIsoDate(day).toLocaleDateString("it-IT", { weekday: "long", day: "numeric", month: "long", year: "numeric" });
      if (!confirm(`Inviare il riepilogo di ${dayLabel} a ${s.to}?`)) return;
      const text = [
        `Riepilogo ${dayLabel}`,
        "",
        ...tasks.map(
          (t) =>
            `${t.completed ? "[x]" : "[ ]"} ${t.remindAt ? t.remindAt.slice(11) + " · " : ""}${t.title} (${listNameOf(t.listId)}, ${PRIO_LABEL[t.priority]})`
        )
      ].join("\n");
      const html = `<h2>Riepilogo ${escapeHtml(dayLabel)}</h2><ul>${tasks
        .map(
          (t) =>
            `<li style="${t.completed ? "text-decoration:line-through;color:#888;" : ""}">${t.remindAt ? `<strong>${escapeHtml(t.remindAt.slice(11))}</strong> · ` : ""}${escapeHtml(t.title)} <span style="color:#888;">(${escapeHtml(listNameOf(t.listId))}, ${escapeHtml(PRIO_LABEL[t.priority])})</span></li>`
        )
        .join("")}</ul>`;
      sendEmail({ subject: `Todo Hub · ${dayLabel}`, text, html })
        .then(() => showToast(`Riepilogo inviato a ${s.to}`, "✉️"))
        .catch((err) => showToast(`Invio non riuscito: ${err.message}`, "❌"));
    }

    function openEmailSettingsModal() {
      const s = loadEmailSettings();
      openModal({
        title: "✉️ Email con Postmark",
        bodyHtml: `
          <div class="ai-note">
            Le email partono dal proxy Todo Hub sul server (serve l'indirizzo del proxy, impostato nel menu Calendari).
            Il mittente deve essere un indirizzo o dominio verificato in Postmark.
          </div>
          <div class="form-field">
            <label class="form-label" for="emailProxy">Indirizzo del proxy</label>
            <input id="emailProxy" class="input" placeholder="http://127.0.0.1:8787" value="${escapeHtml(localStorage.getItem(EXT_PROXY_KEY) || "http://127.0.0.1:8787")}" />
            <p class="form-hint" style="margin:4px 0 0;">Sul Mac lascia http://127.0.0.1:8787. Sul server usa l'indirizzo Tailscale, ad esempio http://100.x.y.z:8787</p>
          </div>
          <div class="form-field">
            <label class="form-label" for="emailToken">Server API token</label>
            <input id="emailToken" class="input" type="password" autocomplete="off" placeholder="Token del Server in Postmark" value="${escapeHtml(s.token || "")}" />
            <p class="form-hint" style="margin:4px 0 0;">Se lo lasci vuoto, il proxy usa la variabile POSTMARK_TOKEN impostata sul server.</p>
          </div>
          <div class="form-field">
            <label class="form-label" for="emailFrom">Mittente (From)</label>
            <input id="emailFrom" class="input" type="email" placeholder="todo@tuodominio.it" value="${escapeHtml(s.from || "")}" />
          </div>
          <div class="form-field">
            <label class="form-label" for="emailTo">Destinatario (To)</label>
            <input id="emailTo" class="input" type="email" placeholder="tu@esempio.it" value="${escapeHtml(s.to || "")}" />
          </div>
          <div class="form-field">
            <label class="form-label" for="emailStream">Message Stream</label>
            <input id="emailStream" class="input" placeholder="outbound" value="${escapeHtml(s.stream || "outbound")}" />
          </div>`,
        footerHtml: `
          <button type="button" class="btn btn-ghost btn-sm" id="cancelModalBtn" style="margin-right:auto;">Chiudi</button>
          <button type="button" class="btn btn-secondary btn-sm" id="emailTestBtn">Invia test</button>
          <button type="button" class="btn btn-primary btn-sm" id="emailSaveBtn">Salva</button>`
      });
      const save = () => {
        const next = {
          token: document.getElementById("emailToken").value.trim(),
          from: document.getElementById("emailFrom").value.trim(),
          to: document.getElementById("emailTo").value.trim(),
          stream: document.getElementById("emailStream").value.trim() || "outbound"
        };
        localStorage.setItem(EXT_PROXY_KEY, document.getElementById("emailProxy").value.trim());
        localStorage.setItem(EMAIL_KEY, JSON.stringify(next));
      };
      document.getElementById("cancelModalBtn").addEventListener("click", closeModal);
      document.getElementById("emailSaveBtn").addEventListener("click", () => {
        save();
        closeModal();
        showToast("Impostazioni email salvate", "✉️");
      });
      document.getElementById("emailTestBtn").addEventListener("click", async (e) => {
        save();
        const btn = e.currentTarget;
        btn.disabled = true;
        btn.textContent = "Invio…";
        try {
          await sendEmail({ subject: "Todo Hub · email di prova", text: "Email di prova da Todo Hub.", html: "<p>Email di prova da Todo Hub.</p>" });
          showToast("Email di prova inviata", "✉️");
        } catch (err) {
          showToast(`Invio non riuscito: ${err.message}`, "❌");
        } finally {
          btn.disabled = false;
          btn.textContent = "Invia test";
        }
      });
    }

    function renderReminderStack() {
      const box = document.getElementById("reminderStack");
      if (!box) return;
      uiState.activeReminders = uiState.activeReminders.filter((id) => {
        const t = state.tasks.find((x) => x.id === id);
        return t && !t.archived && !t.completed;
      });
      box.innerHTML = uiState.activeReminders
        .map((id) => {
          const t = state.tasks.find((x) => x.id === id);
          return `
            <div class="reminder-card" role="alertdialog" aria-label="Promemoria: ${escapeHtml(t.title)}">
              <div class="reminder-head">
                <span>🔔 Promemoria</span>
                <span>${escapeHtml(formatItalianDateTime(t.remindAt))}</span>
              </div>
              <div class="reminder-title">${escapeHtml(t.title)}</div>
              <div class="reminder-actions">
                <button type="button" class="btn btn-secondary btn-sm" data-rem-id="${escapeHtml(t.id)}" data-rem-action="hour">+1 ora</button>
                <button type="button" class="btn btn-secondary btn-sm" data-rem-id="${escapeHtml(t.id)}" data-rem-action="tomorrow">Domani 9:00</button>
                <button type="button" class="btn btn-primary btn-sm" data-rem-id="${escapeHtml(t.id)}" data-rem-action="done">Fatto</button>
                <button type="button" class="icon-btn" data-rem-id="${escapeHtml(t.id)}" data-rem-action="close" aria-label="Chiudi promemoria">${"×"}</button>
              </div>
            </div>`;
        })
        .join("");
    }

    function notifyBrowser(t) {
      if (!("Notification" in window) || Notification.permission !== "granted") return;
      try {
        new Notification(`🔔 ${t.title}`, { body: listNameOf(t.listId) || "Promemoria", tag: t.id });
      } catch (e) {}
    }

    function checkReminders() {
      if (!state) return;
      const now = localIsoDateTime();
      const cutoff = localIsoDateTime(new Date(Date.now() - 86400000));
      let changed = false;
      state.tasks.forEach((t) => {
        if (t.archived || t.completed || !t.remindAt || t.notifiedFor === t.remindAt || t.remindAt > now) return;
        t.notifiedFor = t.remindAt;
        changed = true;
        if (t.remindAt >= cutoff) {
          if (!uiState.activeReminders.includes(t.id)) uiState.activeReminders.push(t.id);
          notifyBrowser(t);
        }
      });
      if (changed) saveSilently();
      renderReminderStack();
    }

    function ensureNotifPermission() {
      if ("Notification" in window && Notification.permission === "default") {
        Notification.requestPermission().catch(() => {});
      }
    }

    function enableNotifications() {
      if (!("Notification" in window)) {
        showToast("Questo browser non supporta le notifiche", "ℹ️");
        return;
      }
      Notification.requestPermission().then((p) => {
        if (p === "granted") showToast("Notifiche attive", "🔔");
        else showToast("Notifiche non attive: i promemoria restano visibili nella pagina", "ℹ️");
      });
    }

    function icsEscape(s) {
      return String(s).replace(/\\/g, "\\\\").replace(/;/g, "\\;").replace(/,/g, "\\,").replace(/\r?\n/g, "\\n");
    }

    function buildIcs(tasks, calName) {
      const stamp = new Date().toISOString().replace(/[-:]/g, "").replace(/\.\d{3}Z$/, "Z");
      const freq = { weekly: "WEEKLY", monthly: "MONTHLY", yearly: "YEARLY" };
      const lines = ["BEGIN:VCALENDAR", "VERSION:2.0", "PRODID:-//Todo Hub//IT", "CALSCALE:GREGORIAN", `X-WR-CALNAME:${icsEscape(calName)}`];
      tasks
        .filter((t) => t.remindAt || t.dueDate)
        .forEach((t) => {
          const withTime = !!t.remindAt;
          const start = withTime ? t.remindAt.replace(/[-:]/g, "") + "00" : t.dueDate.replace(/-/g, "");
          const checklist = (t.checklist || []).map((c) => `${c.done ? "[x]" : "[ ]"} ${c.text}`);
          const desc = [listNameOf(t.listId), t.notes, checklist.join("\n")].filter(Boolean).join("\n\n");
          lines.push("BEGIN:VEVENT", `UID:${t.id}@todo-hub`, `DTSTAMP:${stamp}`);
          lines.push(withTime ? `DTSTART:${start}` : `DTSTART;VALUE=DATE:${start}`);
          lines.push(`SUMMARY:${icsEscape(t.title)}`, `DESCRIPTION:${icsEscape(desc)}`);
          if (withTime) {
            lines.push("BEGIN:VALARM", "TRIGGER:PT0M", "ACTION:DISPLAY", `DESCRIPTION:${icsEscape(t.title)}`, "END:VALARM");
          }
          if (freq[t.recurrence]) lines.push(`RRULE:FREQ=${freq[t.recurrence]}`);
          lines.push("END:VEVENT");
        });
      lines.push("END:VCALENDAR");
      return lines.join("\r\n");
    }

    function downloadIcs(filename, text) {
      const blob = new Blob([text], { type: "text/calendar;charset=utf-8" });
      const url = URL.createObjectURL(blob);
      const a = document.createElement("a");
      a.href = url;
      a.download = filename;
      document.body.appendChild(a);
      a.click();
      a.remove();
      setTimeout(() => URL.revokeObjectURL(url), 1000);
    }

    function slugify(s) {
      return String(s)
        .toLowerCase()
        .normalize("NFD")
        .replace(/[\u0300-\u036f]/g, "")
        .replace(/[^a-z0-9]+/g, "-")
        .replace(/^-|-$/g, "")
        .slice(0, 50) || "task";
    }

    function exportRemindersIcs() {
      const open = state.tasks.filter((t) => !t.archived && !t.completed && (t.remindAt || t.dueDate));
      if (!open.length) {
        showToast("Nessun task con scadenza o promemoria da esportare", "ℹ️");
        return;
      }
      downloadIcs(`todo-hub-promemoria-${todayIso().replace(/-/g, "")}.ics`, buildIcs(open, "Todo Hub"));
      showToast(`Esportati ${open.length} elementi nel calendario`, "📅");
    }

    /* =========================================================================
       CALENDARIO
       ========================================================================= */
    /* =========================================================================
       STATISTICHE · SU COSA LAVORARE ORA · CALENDARI ESTERNI · TAG AUTOMATICI
       ========================================================================= */
    const EXT_CAL_KEY = "chrome_todo_hub_ext_cal_v1";
    const WEEKDAY_IDX = { MO: 0, TU: 1, WE: 2, TH: 3, FR: 4, SA: 5, SU: 6 };
    const TECH_TAG_RULES = [
      { name: "GitHub", color: "#24292f", re: /github|pull request|\bpr\b|\bmerge\b|\bcommit\b|\brepo\b|\bissue\b/i },
      { name: "PHP", color: "#777bb4", re: /\bphp\b|laravel|symfony|composer|wordpress|codeigniter/i },
      { name: "JavaScript", color: "#c9a000", re: /javascript|\bjs\b|\bnode\b|\bnpm\b|react|\bvue\b|typescript|\bts\b/i },
      { name: "HTML", color: "#e34c26", re: /\bhtml\b|\bdom\b|\btemplate\b/i },
      { name: "CSS", color: "#2965f1", re: /\bcss\b|\bscss\b|tailwind|\bstile\b|\blayout\b|responsive/i },
      { name: "Bug", color: "#dc2626", re: /\bbug\b|errore|\bfix\b|\bcrash\b|non funziona/i },
      { name: "Deploy", color: "#0d9488", re: /deploy|\bserver\b|\brelease\b|produzione|hosting|\bftp\b/i },
      { name: "Documentazione", color: "#7c3aed", re: /documentaz|readme|\bdocs?\b|\bguida\b/i },
      { name: "Amministrazione", color: "#64748b", re: /fattur|pagament|\bbanca\b|tasse|contabil|\biva\b/i }
    ];

    function dayNum(iso) {
      const [y, m, d] = iso.split("-").map(Number);
      return Math.round(Date.UTC(y, m - 1, d) / 86400000);
    }

    function isoFromDayNum(n) {
      return new Date(n * 86400000).toISOString().slice(0, 10);
    }

    function shortDayLabel(iso) {
      return `${iso.slice(8)}/${iso.slice(5, 7)}`;
    }

    /* ---------- Su cosa lavorare ora ---------- */
    function focusScore(t, today) {
      let score = 0;
      const reasons = [];
      if (t.dueDate) {
        const diff = dayNum(t.dueDate) - dayNum(today);
        if (diff < 0) {
          score += 100 + Math.min(-diff, 14) * 2;
          reasons.push(diff === -1 ? "scaduto ieri" : `scaduto da ${-diff} giorni`);
        } else if (diff === 0) {
          score += 60;
          reasons.push("scade oggi");
        } else if (diff <= 2) {
          score += 25;
          reasons.push(diff === 1 ? "scade domani" : `scade tra ${diff} giorni`);
        }
      }
      if (t.remindAt) {
        if (t.remindAt <= localIsoDateTime()) {
          score += 50;
          reasons.push("promemoria passato");
        } else if (t.remindAt.slice(0, 10) === today) {
          score += 35;
          reasons.push(`promemoria alle ${t.remindAt.slice(11)}`);
        }
      }
      if (t.priority === "high") {
        score += 30;
        reasons.push("priorità alta");
      } else if (t.priority === "low") {
        score -= 10;
      } else {
        score += 10;
      }
      const age = Math.floor((Date.now() - Date.parse(t.createdAt)) / 86400000);
      if (age > 14) {
        score += Math.min(age, 60) * 0.5;
        reasons.push(`aperto da ${age} giorni`);
      }
      return { score, reasons };
    }

    function focusTasksRanked() {
      const today = todayIso();
      const activeIds = new Set(state.lists.filter((l) => !l.archived).map((l) => l.id));
      return state.tasks
        .filter((t) => !t.archived && !t.completed && activeIds.has(t.listId))
        .map((t) => ({ task: t, ...focusScore(t, today) }))
        .filter((x) => x.score > 0)
        .sort((a, b) => b.score - a.score)
        .slice(0, 3);
    }

    function focusCardHtml(ranked) {
      if (!ranked.length) return "";
      return `
        <section class="focus-card" aria-label="Su cosa lavorare ora">
          <div class="focus-head">
            <h3>🎯 Su cosa lavorare ora</h3>
            <span class="form-hint">in base a scadenze, promemoria, priorità ed età</span>
          </div>
          <ol class="focus-list">
            ${ranked
              .map(
                (x, i) => `
              <li>
                <button type="button" class="focus-item" data-focus-open="${escapeHtml(x.task.id)}">
                  <span class="focus-num">${i + 1}</span>
                  <span class="focus-main">
                    <span class="focus-title">${escapeHtml(x.task.title)}</span>
                    <span class="focus-reason">${escapeHtml(x.reasons.join(" · ") || "priorità normale")} · ${escapeHtml(listNameOf(x.task.listId))}</span>
                  </span>
                </button>
              </li>`
              )
              .join("")}
          </ol>
        </section>`;
    }

    /* ---------- Statistiche ---------- */
    function completedDay(t) {
      return t.completedAt ? formatIsoDate(new Date(t.completedAt)) : "";
    }

    function statsData() {
      const today = todayIso();
      const td = dayNum(today);
      const done = state.tasks.filter((t) => t.completed && t.completedAt);
      const perDay = new Map();
      done.forEach((t) => {
        const d = completedDay(t);
        perDay.set(d, (perDay.get(d) || 0) + 1);
      });
      const countRange = (fromNum, toNum) => {
        let n = 0;
        for (let d = fromNum; d <= toNum; d++) n += perDay.get(isoFromDayNum(d)) || 0;
        return n;
      };
      const weekday = (new Date(td * 86400000).getUTCDay() + 6) % 7;
      const weekStart = td - weekday;
      const monthStart = dayNum(today.slice(0, 8) + "01");

      let streak = 0;
      let cursor = perDay.get(today) ? td : td - 1;
      while (perDay.get(isoFromDayNum(cursor))) {
        streak++;
        cursor--;
      }

      const days = [];
      for (let d = td - 13; d <= td; d++) {
        const iso = isoFromDayNum(d);
        days.push({ label: shortDayLabel(iso), n: perDay.get(iso) || 0, today: d === td });
      }
      const weeks = [];
      for (let w = 7; w >= 0; w--) {
        const start = weekStart - w * 7;
        weeks.push({ label: shortDayLabel(isoFromDayNum(start)), n: countRange(start, start + 6) });
      }

      const monthDone = done.filter((t) => {
        const n = dayNum(completedDay(t));
        return n >= monthStart && n <= td;
      });
      const tagCount = new Map();
      const listCount = new Map();
      monthDone.forEach((t) => {
        (t.tagIds || []).forEach((id) => {
          const tag = getTagById(id);
          if (tag) tagCount.set(tag.name, (tagCount.get(tag.name) || 0) + 1);
        });
        const ln = listNameOf(t.listId) || "Senza lista";
        listCount.set(ln, (listCount.get(ln) || 0) + 1);
      });
      const activeIds = new Set(state.lists.filter((l) => !l.archived).map((l) => l.id));
      const open = state.tasks.filter((t) => !t.archived && !t.completed && activeIds.has(t.listId));

      return {
        today: countRange(td, td),
        week: countRange(td - 6, td),
        month: countRange(monthStart, td),
        total: done.length,
        open: open.length,
        overdue: open.filter((t) => t.dueDate && t.dueDate < today).length,
        streak,
        days,
        weeks,
        topTags: [...tagCount.entries()].sort((a, b) => b[1] - a[1]).slice(0, 8),
        topLists: [...listCount.entries()].sort((a, b) => b[1] - a[1]).slice(0, 8),
        noDate: state.tasks.filter((t) => t.completed && !t.completedAt).length
      };
    }

    function barChartHtml(items, title) {
      const max = Math.max(1, ...items.map((i) => i.n));
      return `
        <div class="stat-panel">
          <h3>${escapeHtml(title)}</h3>
          <div class="bar-chart">
            ${items
              .map(
                (i) => `
              <div class="bar-col ${i.today ? "is-today" : ""}" title="${escapeHtml(i.label)}: ${i.n}">
                <span class="bar-value">${i.n || ""}</span>
                <span class="bar-track"><span class="bar-fill" style="height:${Math.round((i.n / max) * 100)}%"></span></span>
                <span class="bar-label">${escapeHtml(i.label)}</span>
              </div>`
              )
              .join("")}
          </div>
        </div>`;
    }

    function rankPanelHtml(title, entries) {
      const max = Math.max(1, ...entries.map((e) => e[1]));
      const rows = entries.length
        ? entries
            .map(
              ([name, n]) => `
          <div class="rank-row">
            <span>${escapeHtml(name)}</span>
            <span class="rank-bar"><span style="width:${Math.round((n / max) * 100)}%"></span></span>
            <span class="rank-n">${n}</span>
          </div>`
            )
            .join("")
        : `<p class="form-hint" style="margin:0;">Nessun task completato questo mese.</p>`;
      return `<div class="stat-panel"><h3>${escapeHtml(title)}</h3>${rows}</div>`;
    }

    function renderStatsBoard() {
      const s = statsData();
      document.getElementById("boardHero").style.display = "flex";
      document.querySelector(".quick-add-card").style.display = "none";
      document.querySelector(".filter-bar").style.display = "none";
      document.getElementById("statsGrid").style.display = "none";
      document.querySelector(".progress-wrap").style.display = "none";

      const badge = document.getElementById("boardIconBadge");
      badge.textContent = "📊";
      badge.style.background = hexToRgba("#10b981", 0.16);
      badge.style.borderColor = hexToRgba("#10b981", 0.38);
      document.getElementById("boardTitle").innerHTML = `<span>Statistiche</span>`;
      document.getElementById("boardDesc").textContent = "Task completati nel tempo, costanza, tag e liste";
      if (uiState.selectMode) {
        uiState.selectMode = false;
        uiState.selectedTaskIds = new Set();
      }
      uiState.visibleTaskIds = [];
      renderBulkBar();

      const tiles = [
        ["Oggi", s.today],
        ["Ultimi 7 giorni", s.week],
        ["Questo mese", s.month],
        ["Totale completati", s.total],
        ["Aperti", s.open],
        ["Scaduti", s.overdue]
      ];
      document.getElementById("tasksContainer").innerHTML = `
        <div class="stat-tiles">
          ${tiles.map(([label, val]) => `<div class="stat-tile"><span class="stat-value">${val}</span><span class="stat-label">${escapeHtml(label)}</span></div>`).join("")}
        </div>
        <p class="stat-streak">🔥 ${s.streak} ${s.streak === 1 ? "giorno" : "giorni"} di fila con almeno un task completato</p>
        ${barChartHtml(s.days, "Ultimi 14 giorni")}
        ${barChartHtml(s.weeks, "Ultime 8 settimane")}
        <div class="stat-grid-2">
          ${rankPanelHtml("Tag del mese", s.topTags)}
          ${rankPanelHtml("Liste del mese", s.topLists)}
        </div>
        ${s.noDate ? `<p class="form-hint">${s.noDate} task completati prima di questo aggiornamento non hanno data e non entrano nei grafici.</p>` : ""}`;
    }

    /* ---------- Calendari esterni (.ics importati) ---------- */
    function loadExtCals() {
      try {
        const arr = JSON.parse(localStorage.getItem(EXT_CAL_KEY) || "[]");
        return Array.isArray(arr) ? arr : [];
      } catch (e) {
        return [];
      }
    }

    function saveExtCals(arr) {
      try {
        localStorage.setItem(EXT_CAL_KEY, JSON.stringify(arr));
      } catch (e) {
        showToast("Spazio locale pieno: calendario non salvato", "❌");
      }
    }

    function icsUnescape(s) {
      return String(s).replace(/\\n/gi, "\n").replace(/\\([,;\\])/g, "$1");
    }

    function parseIcsDateValue(val) {
      const m = /^(\d{4})(\d{2})(\d{2})(?:T(\d{2})(\d{2})(\d{2})?(Z)?)?$/.exec(String(val || ""));
      if (!m) return null;
      const date = `${m[1]}-${m[2]}-${m[3]}`;
      if (!m[4]) return { date, time: "" };
      if (m[7]) {
        const d = new Date(Date.UTC(+m[1], +m[2] - 1, +m[3], +m[4], +m[5], +(m[6] || 0)));
        return { date: formatIsoDate(d), time: `${pad2(d.getHours())}:${pad2(d.getMinutes())}` };
      }
      return { date, time: `${m[4]}:${m[5]}` };
    }

    function parseIcsRule(val) {
      const kv = {};
      String(val)
        .split(";")
        .forEach((p) => {
          const i = p.indexOf("=");
          if (i > 0) kv[p.slice(0, i).toUpperCase()] = p.slice(i + 1);
        });
      if (!["DAILY", "WEEKLY", "MONTHLY", "YEARLY"].includes(kv.FREQ)) return null;
      return {
        freq: kv.FREQ,
        interval: Math.max(1, parseInt(kv.INTERVAL, 10) || 1),
        count: parseInt(kv.COUNT, 10) || 0,
        until: kv.UNTIL ? (parseIcsDateValue(kv.UNTIL) || {}).date || "" : "",
        byday: kv.BYDAY
          ? kv.BYDAY.split(",").map((d) => WEEKDAY_IDX[d.slice(-2).toUpperCase()]).filter((n) => n !== undefined)
          : []
      };
    }

    function parseIcsText(text) {
      const lines = String(text).replace(/\r?\n[ \t]/g, "").split(/\r?\n/);
      const raw = [];
      let cur = null;
      lines.forEach((line) => {
        if (line === "BEGIN:VEVENT") {
          cur = {};
          return;
        }
        if (line === "END:VEVENT") {
          if (cur) raw.push(cur);
          cur = null;
          return;
        }
        if (!cur) return;
        const i = line.indexOf(":");
        if (i < 0) return;
        const name = line.slice(0, i).split(";")[0].toUpperCase();
        if (name === "EXDATE") (cur.EXDATE = cur.EXDATE || []).push(line.slice(i + 1));
        else cur[name] = line.slice(i + 1);
      });

      const skipped = new Map();
      const addSkip = (uid, date) => {
        if (!skipped.has(uid)) skipped.set(uid, new Set());
        skipped.get(uid).add(date);
      };
      raw.forEach((ev) => {
        const uid = ev.UID || "";
        if (ev["RECURRENCE-ID"]) {
          const rid = parseIcsDateValue(ev["RECURRENCE-ID"]);
          if (rid) addSkip(uid, rid.date);
        }
        (ev.EXDATE || []).forEach((list) =>
          list.split(",").forEach((v) => {
            const d = parseIcsDateValue(v);
            if (d) addSkip(uid, d.date);
          })
        );
      });

      return raw
        .filter((ev) => String(ev.STATUS || "").toUpperCase() !== "CANCELLED")
        .map((ev) => {
          const start = parseIcsDateValue(ev.DTSTART);
          if (!start) return null;
          const uid = ev.UID || `${ev.DTSTART}-${ev.SUMMARY}`;
          return {
            uid,
            title: icsUnescape(ev.SUMMARY || "(senza titolo)"),
            date: start.date,
            time: start.time,
            rule: ev.RRULE ? parseIcsRule(ev.RRULE) : null,
            skip: [...(skipped.get(ev.UID || "") || [])]
          };
        })
        .filter(Boolean);
    }

    function extOccurrenceDates(ev, fromNum, toNum) {
      const startNum = dayNum(ev.date);
      const out = [];
      if (!ev.rule) {
        if (startNum >= fromNum && startNum <= toNum) out.push(ev.date);
        return out;
      }
      const r = ev.rule;
      const [sy, sm, sd] = ev.date.split("-").map(Number);
      const startWd = (new Date(startNum * 86400000).getUTCDay() + 6) % 7;
      const weekdays = r.byday.length ? r.byday : [startWd];
      const end = Math.min(toNum, r.until ? dayNum(r.until) : toNum);
      let count = 0;
      for (let n = startNum; n <= end && out.length < 500; n++) {
        const iso = isoFromDayNum(n);
        const [y, m, d] = iso.split("-").map(Number);
        const diff = n - startNum;
        const wd = (new Date(n * 86400000).getUTCDay() + 6) % 7;
        let hit = false;
        if (r.freq === "DAILY") hit = diff % r.interval === 0;
        else if (r.freq === "WEEKLY") hit = Math.floor((diff + startWd) / 7) % r.interval === 0 && weekdays.includes(wd);
        else if (r.freq === "MONTHLY") hit = (y - sy) * 12 + (m - sm) >= 0 && ((y - sy) * 12 + (m - sm)) % r.interval === 0 && d === sd;
        else if (r.freq === "YEARLY") hit = y >= sy && (y - sy) % r.interval === 0 && m === sm && d === sd;
        if (!hit) continue;
        count++;
        if (r.count && count > r.count) break;
        if (n >= fromNum && !(ev.skip || []).includes(iso)) out.push(iso);
      }
      return out;
    }

    function extEventsBetween(fromIso, toIso) {
      const from = dayNum(fromIso);
      const to = dayNum(toIso);
      const out = [];
      loadExtCals().forEach((cal) => {
        (cal.events || []).forEach((ev) => {
          extOccurrenceDates(ev, from, to).forEach((iso) => {
            out.push({
              ext: true,
              calName: cal.name,
              time: ev.time,
              date: iso,
              task: { id: `ext-${ev.uid}-${iso}`, title: ev.title, completed: false, listId: "" }
            });
          });
        });
      });
      return out;
    }

    function importExtCalFile(file) {
      const reader = new FileReader();
      reader.onload = (ev) => {
        const events = parseIcsText(String(ev.target.result || ""));
        if (!events.length) {
          showToast("Nessun evento trovato in questo file .ics", "⚠️");
          return;
        }
        const name = file.name.replace(/\.ics$/i, "");
        const cals = loadExtCals().filter((c) => c.name !== name);
        cals.push({ name, importedAt: new Date().toISOString(), events });
        saveExtCals(cals);
        renderAll();
        showToast(`${events.length} eventi importati da "${name}"`, "📅");
      };
      reader.readAsText(file);
    }

    const EXT_PROXY_KEY = "chrome_todo_hub_ics_proxy_v1";
    const EXT_SYNC_MS = 30 * 60000;

    async function syncUrlCal(cal) {
      const base = (localStorage.getItem(EXT_PROXY_KEY) || "").replace(/\/+$/, "");
      let status;
      try {
        if (!base) throw new Error("indirizzo del proxy non impostato");
        const res = await fetch(`${base}/ics?url=${encodeURIComponent(cal.url)}`, { cache: "no-store" });
        const text = await res.text();
        if (!res.ok) throw new Error(text || `errore ${res.status}`);
        if (!text.includes("BEGIN:VCALENDAR")) throw new Error("il link non restituisce un calendario .ics");
        status = { events: parseIcsText(text) };
      } catch (err) {
        const msg = err instanceof TypeError ? "proxy non raggiungibile (controlla indirizzo e Tailscale)" : err.message;
        status = { error: msg };
      }
      const all = loadExtCals();
      const target = all.find((c) => c.id === cal.id);
      if (!target) return { error: "calendario non trovato" };
      if (status.error) {
        target.error = status.error;
      } else {
        target.events = status.events;
        target.lastSync = new Date().toISOString();
        target.error = "";
      }
      saveExtCals(all);
      return status;
    }

    async function syncDueUrlCals({ force = false, silent = false } = {}) {
      const now = Date.now();
      const due = loadExtCals().filter(
        (c) => c.url && (force || !c.lastSync || now - Date.parse(c.lastSync) >= EXT_SYNC_MS)
      );
      if (!due.length) return;
      const results = await Promise.all(due.map((c) => syncUrlCal(c)));
      const failed = results.filter((r) => r.error).length;
      if (uiState.smartView === "calendar") renderAll();
      if (!silent) showToast(failed ? `${failed} calendari non aggiornati` : "Calendari aggiornati", failed ? "⚠️" : "📅");
    }

    function openExtCalModal() {
      const subs = loadExtCals().filter((c) => c.url);
      const savedProxy = localStorage.getItem(EXT_PROXY_KEY) || "";
      openModal({
        title: "📅 Calendari collegati da link",
        bodyHtml: `
          <div class="ai-note">
            Incolla il link ICS del calendario (Outlook: Calendario → Pubblica calendario → copia link ICS).
            Il calendario si aggiorna da solo ogni 30 minuti, senza duplicati.
            Il browser non può leggere il link direttamente: serve il proxy <code>todo-hub-proxy.js</code> sul tuo server.
          </div>
          <div class="form-field">
            <label class="form-label" for="extUrl">Link ICS</label>
            <input id="extUrl" class="input" type="url" placeholder="https://outlook.office365.com/.../calendar.ics" />
          </div>
          <div class="form-field">
            <label class="form-label" for="extName">Nome</label>
            <input id="extName" class="input" placeholder="Es. Lavoro" />
          </div>
          <div class="form-field">
            <label class="form-label" for="extProxy">Indirizzo del proxy</label>
            <input id="extProxy" class="input" placeholder="http://nome-server:8787" value="${escapeHtml(savedProxy)}" />
            <p class="form-hint" style="margin:4px 0 0;">Usa l'indirizzo Tailscale del server, ad esempio http://100.x.y.z:8787</p>
          </div>
          <div>
            <span class="form-label">Calendari collegati (${subs.length})</span>
            ${
              subs.length
                ? subs
                    .map((c) => {
                      const status = c.error
                        ? `⚠️ ${escapeHtml(c.error)}`
                        : c.lastSync
                          ? `Aggiornato ${escapeHtml(new Date(c.lastSync).toLocaleString("it-IT", { dateStyle: "short", timeStyle: "short" }))}`
                          : "Non ancora sincronizzato";
                      return `
              <div class="tag-row">
                <span class="tag-row-title">📅 ${escapeHtml(c.name)} · ${c.events.length} eventi</span>
                <span class="form-hint">${status}</span>
                <span class="tag-row-pills">
                  <button type="button" class="btn btn-secondary btn-sm" data-ext-refresh="${escapeHtml(c.id)}">Aggiorna ora</button>
                  <button type="button" class="btn btn-danger-soft btn-sm" data-ext-remove="${escapeHtml(c.id)}">Rimuovi</button>
                </span>
              </div>`;
                    })
                    .join("")
                : `<p class="form-hint">Nessun calendario collegato.</p>`
            }
          </div>`,
        footerHtml: `
          <button type="button" class="btn btn-ghost btn-sm" id="cancelModalBtn" style="margin-right:auto;">Chiudi</button>
          <button type="button" class="btn btn-primary btn-sm" id="extSaveBtn">Collega e sincronizza</button>`
      });
      document.querySelector(".modal-card").classList.add("wide");
      document.getElementById("cancelModalBtn").addEventListener("click", closeModal);

      document.getElementById("extSaveBtn").addEventListener("click", async (e) => {
        const btn = e.currentTarget;
        const url = document.getElementById("extUrl").value.trim();
        const name = document.getElementById("extName").value.trim();
        const proxy = document.getElementById("extProxy").value.trim();
        let parsed = null;
        try {
          parsed = new URL(url);
        } catch (err) {}
        if (!parsed || parsed.protocol !== "https:") {
          showToast("Inserisci un link https valido", "⚠️");
          return;
        }
        localStorage.setItem(EXT_PROXY_KEY, proxy);
        const all = loadExtCals();
        let cal = all.find((c) => c.url === url);
        if (!cal) {
          cal = { id: uid("cal"), url, name: name || "Calendario", events: [], lastSync: "", error: "" };
          all.push(cal);
        } else if (name) {
          cal.name = name;
        }
        saveExtCals(all);
        btn.disabled = true;
        btn.textContent = "Sincronizzo…";
        const res = await syncUrlCal(cal);
        showToast(res.error ? `Non sincronizzato: ${res.error}` : `${res.events.length} eventi sincronizzati`, res.error ? "⚠️" : "📅");
        closeModal();
        renderAll();
      });

      document.querySelectorAll("[data-ext-refresh]").forEach((b) => {
        b.addEventListener("click", async () => {
          const cal = loadExtCals().find((c) => c.id === b.dataset.extRefresh);
          if (!cal) return;
          b.disabled = true;
          const res = await syncUrlCal(cal);
          showToast(res.error ? `Non aggiornato: ${res.error}` : `${res.events.length} eventi aggiornati`, res.error ? "⚠️" : "📅");
          renderAll();
          openExtCalModal();
        });
      });
      document.querySelectorAll("[data-ext-remove]").forEach((b) => {
        b.addEventListener("click", () => {
          const cal = loadExtCals().find((c) => c.id === b.dataset.extRemove);
          if (!cal || !confirm(`Rimuovere "${cal.name}" e i suoi eventi?`)) return;
          saveExtCals(loadExtCals().filter((c) => c.id !== cal.id));
          renderAll();
          openExtCalModal();
        });
      });
    }

    function clearExtCals() {
      const cals = loadExtCals();
      if (!cals.length) {
        showToast("Nessun calendario esterno importato", "ℹ️");
        return;
      }
      if (!confirm(`Rimuovere i ${cals.length} calendari esterni importati?`)) return;
      localStorage.removeItem(EXT_CAL_KEY);
      renderAll();
      showToast("Calendari esterni rimossi", "🗑️");
    }

    /* ---------- Tag automatici ---------- */
    const AI_TAGS_SCHEMA = {
      type: "object",
      additionalProperties: false,
      required: ["items"],
      properties: {
        items: {
          type: "array",
          items: {
            type: "object",
            additionalProperties: false,
            required: ["id", "tags"],
            properties: {
              id: { type: "string" },
              tags: { type: "array", items: { type: "string" } }
            }
          }
        }
      }
    };

    function localTagNames(t) {
      const text = [t.title, t.notes, ...(t.checklist || []).map((c) => c.text)].join(" ");
      return TECH_TAG_RULES.filter((r) => r.re.test(text)).map((r) => r.name);
    }

    function tagColorFor(name) {
      const key = String(name).toLowerCase();
      const existing = state.tags.find((t) => t.name.toLowerCase() === key);
      if (existing) return existing.color;
      const rule = TECH_TAG_RULES.find((r) => r.name.toLowerCase() === key);
      return rule ? rule.color : "#6366f1";
    }

    function ensureTagByName(name) {
      const key = String(name).trim().toLowerCase();
      let tag = state.tags.find((x) => x.name.toLowerCase() === key);
      if (!tag) {
        const rule = TECH_TAG_RULES.find((r) => r.name.toLowerCase() === key);
        tag = { id: uid("tag"), name: rule ? rule.name : String(name).trim().slice(0, 30), color: tagColorFor(name) };
        state.tags.push(tag);
      }
      return tag;
    }

    function tagSystemPrompt() {
      return [
        "Sei un assistente che assegna tag a task di una todo list personale, in italiano.",
        "L'utente lavora spesso con GitHub, PHP, HTML, JavaScript e CSS: riconosci questi linguaggi e strumenti anche quando sono citati in modo implicito (es. 'pull request', 'composer', 'DOM').",
        "Regole:",
        "- Per ogni task restituisci da 0 a 3 tag brevi (1-2 parole).",
        `- Preferisci questi tag: ${JSON.stringify(TECH_TAG_RULES.map((r) => r.name).concat(["Riunione", "Idea", "Cliente", "Test"]))}.`,
        `- Puoi usare anche questi tag già esistenti: ${JSON.stringify(state.tags.map((t) => t.name))}.`,
        "- Se il task non ha un tema chiaro, restituisci tags vuoto. Non inventare.",
        "- Restituisci un elemento per ogni id ricevuto, con lo stesso id."
      ].join("\n");
    }

    function tagScopeIds() {
      if (uiState.selectedTaskIds.size) return [...uiState.selectedTaskIds];
      const activeIds = new Set(state.lists.filter((l) => !l.archived).map((l) => l.id));
      const listId = uiState.smartView === "today" ? null : (getActiveList() || {}).id;
      return state.tasks
        .filter(
          (t) =>
            !t.archived &&
            !t.completed &&
            activeIds.has(t.listId) &&
            (!t.tagIds || !t.tagIds.length) &&
            (!listId || t.listId === listId)
        )
        .map((t) => t.id);
    }

    function openAiTagModal() {
      const ids = tagScopeIds();
      if (!ids.length) {
        showToast("Nessun task aperto senza tag da elaborare", "🎉");
        return;
      }
      if (aiIsReady()) runAiTags(ids);
      else runLocalTags(ids);
    }

    function runLocalTags(ids) {
      const byId = new Map(state.tasks.map((t) => [t.id, t]));
      const tasks = ids.map((id) => byId.get(id)).filter(Boolean);
      showTagPreview(tasks, new Map(), false);
    }

    async function runAiTags(ids) {
      const flow = ++aiFlowId;
      const byId = new Map(state.tasks.map((t) => [t.id, t]));
      const tasks = ids.map((id) => byId.get(id)).filter(Boolean);
      openModal({
        title: "🏷️ Assegno i tag con AI",
        bodyHtml: aiSpinnerHtml(`Analizzo ${tasks.length} task…`),
        footerHtml: `<button type="button" class="btn btn-ghost btn-sm" id="cancelModalBtn">Annulla</button>`
      });
      document.getElementById("cancelModalBtn").addEventListener("click", closeModal);

      const suggestions = new Map();
      try {
        const system = tagSystemPrompt();
        for (let i = 0; i < tasks.length; i += AI_OPTIMIZE_CHUNK) {
          if (flow !== aiFlowId) return;
          document.getElementById("modalBody").innerHTML = aiSpinnerHtml(`Blocco ${Math.floor(i / AI_OPTIMIZE_CHUNK) + 1}…`);
          const chunk = tasks.slice(i, i + AI_OPTIMIZE_CHUNK);
          const out = await callAi({
            system,
            user: JSON.stringify(
              chunk.map((t) => ({
                id: t.id,
                titolo: t.title,
                lista: listNameOf(t.listId),
                note: String(t.notes || "").slice(0, 300),
                checklist: (t.checklist || []).map((c) => c.text)
              }))
            ),
            schema: AI_TAGS_SCHEMA,
            schemaName: "task_tags"
          });
          (Array.isArray(out.items) ? out.items : []).forEach((it) => suggestions.set(it.id, it.tags || []));
        }
        if (flow !== aiFlowId) return;
        showTagPreview(tasks, suggestions, true);
      } catch (err) {
        if (flow !== aiFlowId) return;
        document.getElementById("modalBody").innerHTML = aiErrorHtml(err.message);
        document.getElementById("modalFooter").innerHTML = `
          <button type="button" class="btn btn-ghost btn-sm" id="cancelModalBtn">Chiudi</button>
          <button type="button" class="btn btn-primary btn-sm" id="aiRetryBtn">Riprova</button>`;
        document.getElementById("cancelModalBtn").addEventListener("click", closeModal);
        document.getElementById("aiRetryBtn").addEventListener("click", () => runAiTags(ids));
      }
    }

    function showTagPreview(tasks, suggestions, usedAi) {
      const rows = tasks
        .map((t) => {
          const names = [...new Set([...(suggestions.get(t.id) || []), ...localTagNames(t)])]
            .map((n) => String(n).trim())
            .filter(Boolean)
            .slice(0, 3);
          return { task: t, names };
        })
        .filter((r) => r.names.length);

      const hint = usedAi
        ? "Suggerimenti dell'AI, integrati con le regole locali per GitHub, PHP, HTML, JavaScript e CSS. Clic su un tag per escluderlo."
        : `Regole locali (nessuna chiamata AI). Configura l'AI nelle impostazioni per suggerimenti più precisi. Clic su un tag per escluderlo.`;

      openModal({
        title: `🏷️ ${rows.length} task con tag suggeriti`,
        bodyHtml: `
          <p class="form-hint" style="margin:0 0 8px;">${escapeHtml(hint)}</p>
          ${
            rows.length
              ? rows
                  .map(
                    (r) => `
            <div class="tag-row">
              <span class="tag-row-title">${escapeHtml(r.task.title)}</span>
              <span class="tag-row-pills">
                ${r.names
                  .map(
                    (n) => `<button type="button" class="tag-pill selectable selected" data-tag-pick="${escapeHtml(r.task.id)}" data-tag-name="${escapeHtml(n)}"
                  style="background:${hexToRgba(tagColorFor(n), 0.16)}; color:${escapeHtml(tagColorFor(n))}; border-color:${hexToRgba(tagColorFor(n), 0.4)};">#${escapeHtml(n)}</button>`
                  )
                  .join("")}
              </span>
            </div>`
                  )
                  .join("")
              : `<p class="form-hint">Nessun tag riconosciuto in questi task. Aggiungine uno a mano o prova con l'AI.</p>`
          }`,
        footerHtml: `
          <button type="button" class="btn btn-ghost btn-sm" id="cancelModalBtn" style="margin-right:auto;">Annulla</button>
          <button type="button" class="btn btn-primary btn-sm" id="tagApplyBtn" ${rows.length ? "" : "disabled"}>Applica tag</button>`
      });
      document.querySelector(".modal-card").classList.add("wide");
      document.getElementById("cancelModalBtn").addEventListener("click", closeModal);
      document.querySelectorAll("[data-tag-pick]").forEach((el) => {
        el.addEventListener("click", () => el.classList.toggle("selected"));
      });
      document.getElementById("tagApplyBtn").addEventListener("click", () => {
        const picks = new Map();
        document.querySelectorAll("[data-tag-pick].selected").forEach((el) => {
          const id = el.dataset.tagPick;
          if (!picks.has(id)) picks.set(id, []);
          picks.get(id).push(el.dataset.tagName);
        });
        let touched = 0;
        picks.forEach((names, id) => {
          const t = state.tasks.find((x) => x.id === id);
          if (!t) return;
          const before = (t.tagIds || []).length;
          const ids = names.map((n) => ensureTagByName(n).id);
          t.tagIds = [...new Set([...(t.tagIds || []), ...ids])];
          if (t.tagIds.length !== before) touched++;
        });
        if (!touched) {
          showToast("Nessun tag selezionato", "ℹ️");
          return;
        }
        persistLocal();
        closeModal();
        renderAll();
        showToast(`Tag assegnati a ${touched} task`, "🏷️", undoAction());
      });
    }

    function bindSmartFeatureEvents() {
      document.getElementById("aiTagBtn")?.addEventListener("click", openAiTagModal);
      document.getElementById("importExtCalBtn")?.addEventListener("click", () => {
        const input = document.getElementById("extCalFileInput");
        input.value = "";
        input.click();
      });
      document.getElementById("extCalFileInput")?.addEventListener("change", (e) => {
        const file = e.target.files && e.target.files[0];
        if (file) importExtCalFile(file);
      });
      document.getElementById("clearExtCalBtn")?.addEventListener("click", clearExtCals);
      document.getElementById("linkExtCalBtn")?.addEventListener("click", openExtCalModal);
      document.getElementById("emailSettingsBtn")?.addEventListener("click", openEmailSettingsModal);
      syncDueUrlCals({ silent: true });
      setInterval(() => syncDueUrlCals({ silent: true }), 5 * 60000);
    }

    function calendarEvents() {
      const activeIds = new Set(state.lists.filter((l) => !l.archived).map((l) => l.id));
      return state.tasks
        .filter((t) => !t.archived && activeIds.has(t.listId) && (t.remindAt || t.dueDate))
        .map((t) => ({ task: t, date: t.remindAt ? t.remindAt.slice(0, 10) : t.dueDate }));
    }

    function renderCalendarBoard() {
      if (uiState.calYear === null) {
        const now = new Date();
        uiState.calYear = now.getFullYear();
        uiState.calMonth = now.getMonth();
        uiState.calDay = todayIso();
      }
      if (uiState.selectMode) {
        uiState.selectMode = false;
        uiState.selectedTaskIds = new Set();
      }
      const y = uiState.calYear;
      const m = uiState.calMonth;

      document.getElementById("boardHero").style.display = "flex";
      document.querySelector(".quick-add-card").style.display = "none";
      document.querySelector(".filter-bar").style.display = "none";
      document.getElementById("statsGrid").style.display = "none";
      document.querySelector(".progress-wrap").style.display = "none";

      const badge = document.getElementById("boardIconBadge");
      badge.textContent = "📆";
      badge.style.background = hexToRgba("#8b5cf6", 0.16);
      badge.style.borderColor = hexToRgba("#8b5cf6", 0.38);
      const monthName = new Date(y, m, 1).toLocaleDateString("it-IT", { month: "long", year: "numeric" });
      document.getElementById("boardTitle").innerHTML = `<span style="text-transform:capitalize;">${escapeHtml(monthName)}</span>`;
      document.getElementById("boardDesc").textContent = "Scadenze e promemoria. Clic su un giorno per i dettagli ed esportare in .ics";
      uiState.visibleTaskIds = [];
      renderBulkBar();

      const byDay = new Map();
      const monthEnd = `${y}-${pad2(m + 1)}-${pad2(new Date(y, m + 1, 0).getDate())}`;
      [...calendarEvents(), ...extEventsBetween(`${y}-${pad2(m + 1)}-01`, monthEnd)].forEach((e) => {
        if (!byDay.has(e.date)) byDay.set(e.date, []);
        byDay.get(e.date).push(e);
      });

      const offset = (new Date(y, m, 1).getDay() + 6) % 7;
      const days = new Date(y, m + 1, 0).getDate();
      const today = todayIso();
      let cells = "";
      for (let i = 0; i < offset; i++) cells += `<div class="cal-cell empty" aria-hidden="true"></div>`;
      for (let d = 1; d <= days; d++) {
        const iso = `${y}-${pad2(m + 1)}-${pad2(d)}`;
        const list = byDay.get(iso) || [];
        cells += `
          <button type="button" class="cal-cell ${iso === today ? "today" : ""} ${iso === uiState.calDay ? "selected" : ""}" data-cal-day="${iso}" aria-label="${d} ${escapeHtml(monthName)}, ${list.length} elementi">
            <span class="cal-head">
              <span class="cal-num">${d}</span>
              ${list.length ? `<span class="cal-count">${list.length}</span>` : ""}
            </span>
            <span class="cal-titles">
              ${list.slice(0, 2).map((e) => `<span class="cal-chip ${e.task.completed ? "done" : ""} ${e.ext ? "ext" : ""}">${escapeHtml(e.task.title)}</span>`).join("")}
              ${list.length > 2 ? `<span class="cal-more">+${list.length - 2}</span>` : ""}
            </span>
          </button>`;
      }

      const selList = byDay.get(uiState.calDay) || [];
      const dayLabel = parseIsoDate(uiState.calDay).toLocaleDateString("it-IT", { weekday: "long", day: "numeric", month: "long" });
      const eventsHtml = selList.length
        ? selList
            .map((e) =>
              e.ext
                ? `
            <div class="cal-event ext">
              <div class="cal-event-main">
                <span class="cal-event-title">${escapeHtml(e.task.title)}</span>
                <span class="cal-event-meta">📅 ${escapeHtml(e.calName)} · ${e.time ? escapeHtml(e.time) : "tutto il giorno"}</span>
              </div>
            </div>`
                : `
            <div class="cal-event ${e.task.completed ? "done" : ""}">
              <div class="cal-event-main">
                <span class="cal-event-title">${escapeHtml(e.task.title)}</span>
                <span class="cal-event-meta">${escapeHtml(listNameOf(e.task.listId))}${e.task.remindAt ? ` · 🔔 ${escapeHtml(e.task.remindAt.slice(11))}` : " · scadenza"}${e.task.recurrence && e.task.recurrence !== "none" ? ` · 🔁 ${escapeHtml(RECUR_LABELS[e.task.recurrence])}` : ""}</span>
              </div>
              <div class="cal-event-actions">
                <button type="button" class="btn btn-ghost btn-sm" data-cal-open="${escapeHtml(e.task.id)}">Apri</button>
                <button type="button" class="btn btn-secondary btn-sm" data-cal-ics="${escapeHtml(e.task.id)}">📅 .ics</button>
              </div>
            </div>`
            )
            .join("")
        : `<p class="form-hint" style="margin:0;">Nessuna scadenza o promemoria per questo giorno.</p>`;

      document.getElementById("tasksContainer").innerHTML = `
        <div class="cal-toolbar">
          <div class="cal-nav">
            <button type="button" class="btn btn-secondary btn-sm" data-cal-nav="-1" aria-label="Mese precedente">‹</button>
            <button type="button" class="btn btn-ghost btn-sm" data-cal-nav="0">Oggi</button>
            <button type="button" class="btn btn-secondary btn-sm" data-cal-nav="1" aria-label="Mese successivo">›</button>
          </div>
          <div class="cal-export">
            <button type="button" class="btn btn-secondary btn-sm" data-cal-export="month">Scarica mese .ics</button>
            <button type="button" class="btn btn-secondary btn-sm" data-cal-export="all">Scarica tutto .ics</button>
          </div>
        </div>
        <div class="cal-weekdays">${["Lun", "Mar", "Mer", "Gio", "Ven", "Sab", "Dom"].map((w) => `<span>${w}</span>`).join("")}</div>
        <div class="cal-grid">${cells}</div>
        <div class="cal-day-panel">
          <div class="cal-panel-head">
            <h3>${escapeHtml(dayLabel)}</h3>
            ${selList.length ? `<button type="button" class="btn btn-secondary btn-sm" data-cal-export="day">Scarica giorno .ics</button>` : ""}
          </div>
          ${eventsHtml}
        </div>`;

      const container = document.getElementById("tasksContainer");
      container.querySelectorAll("[data-cal-nav]").forEach((btn) => {
        btn.addEventListener("click", () => {
          const step = Number(btn.dataset.calNav);
          if (step === 0) {
            const now = new Date();
            uiState.calYear = now.getFullYear();
            uiState.calMonth = now.getMonth();
            uiState.calDay = todayIso();
          } else {
            const next = new Date(y, m + step, 1);
            uiState.calYear = next.getFullYear();
            uiState.calMonth = next.getMonth();
            uiState.calDay = formatIsoDate(next);
          }
          renderBoard();
        });
      });
      container.querySelectorAll("[data-cal-day]").forEach((btn) => {
        btn.addEventListener("click", () => {
          uiState.calDay = btn.dataset.calDay;
          renderBoard();
        });
      });
      container.querySelectorAll("[data-cal-export]").forEach((btn) => {
        btn.addEventListener("click", () => {
          const kind = btn.dataset.calExport;
          const monthPrefix = `${y}-${pad2(m + 1)}`;
          let picked;
          let name;
          if (kind === "day") {
            picked = selList.filter((e) => !e.ext).map((e) => e.task);
            name = uiState.calDay;
          } else if (kind === "month") {
            picked = calendarEvents().filter((e) => e.date.startsWith(monthPrefix)).map((e) => e.task);
            name = monthPrefix;
          } else {
            picked = calendarEvents().map((e) => e.task);
            name = "tutto";
          }
          picked = picked.filter((t) => !t.completed);
          if (!picked.length) {
            showToast("Nessun elemento aperto da esportare", "ℹ️");
            return;
          }
          downloadIcs(`todo-hub-${name}.ics`, buildIcs(picked, "Todo Hub"));
          showToast(`Esportati ${picked.length} elementi`, "📅");
        });
      });
      container.querySelectorAll("[data-cal-ics]").forEach((btn) => {
        btn.addEventListener("click", () => {
          const task = state.tasks.find((t) => t.id === btn.dataset.calIcs);
          if (!task) return;
          downloadIcs(`${slugify(task.title)}.ics`, buildIcs([task], "Todo Hub"));
          showToast("Evento .ics scaricato", "📅");
        });
      });
      container.querySelectorAll("[data-cal-open]").forEach((btn) => {
        btn.addEventListener("click", () => openEditTaskModal(btn.dataset.calOpen));
      });
    }

    /* =========================================================================
       DA FOTO: appunti fotografati → task
       ========================================================================= */
    function aiPhotoSystemPrompt() {
      return [
        "Sei un assistente che legge foto di appunti scritti a mano o stampati e li trasforma in task per una todo list personale, in italiano.",
        `Oggi è ${todayLabel()} (${todayIso()}), fuso orario Europe/Rome.`,
        "Leggi tutto il testo della foto. Ogni azione concreta diventa un task. Ignora decorazioni e disegni.",
        "Regole:",
        "- Se una parola non è leggibile con sicurezza, scrivi [?] invece di indovinare.",
        "- title: breve e chiaro (max ~80 caratteri), inizia con un verbo.",
        "- notes: contesto utile in elenco con '• '. Stringa vuota se non c'è nulla da aggiungere. Non inventare.",
        "- priority: 'high' se urgente, importante o con scadenza vicina; 'low' se è 'quando c'è tempo'; altrimenti 'medium'.",
        "- dueDate: solo se l'appunto indica una data o un riferimento temporale; calcolala da oggi. Altrimenti stringa vuota.",
        `- tags: da 0 a 3 tag scelti SOLO tra questi esistenti: ${JSON.stringify(state.tags.map((t) => t.name))}. Non crearne di nuovi.`
      ].join("\n");
    }

    function resizeImageToDataUrl(file, maxSide) {
      return new Promise((resolve, reject) => {
        const url = URL.createObjectURL(file);
        const img = new Image();
        img.onload = () => {
          const scale = Math.min(1, maxSide / Math.max(img.naturalWidth, img.naturalHeight));
          const canvas = document.createElement("canvas");
          canvas.width = Math.round(img.naturalWidth * scale);
          canvas.height = Math.round(img.naturalHeight * scale);
          canvas.getContext("2d").drawImage(img, 0, 0, canvas.width, canvas.height);
          URL.revokeObjectURL(url);
          resolve(canvas.toDataURL("image/jpeg", 0.85));
        };
        img.onerror = () => {
          URL.revokeObjectURL(url);
          reject(new Error("Non riesco a leggere questa immagine. Prova con un'altra foto."));
        };
        img.src = url;
      });
    }

    async function processPhoto(file) {
      const flow = ++aiFlowId;
      openModal({
        title: "📷 Leggo gli appunti",
        bodyHtml: aiSpinnerHtml("Preparo la foto e leggo gli appunti…"),
        footerHtml: `<button type="button" class="btn btn-ghost btn-sm" id="cancelModalBtn">Annulla</button>`
      });
      document.getElementById("cancelModalBtn").addEventListener("click", closeModal);

      try {
        const dataUrl = await resizeImageToDataUrl(file, 1600);
        if (flow !== aiFlowId) return;
        document.getElementById("modalBody").innerHTML = aiSpinnerHtml("Estraggo i task…");
        const out = await callAi({
          system: aiPhotoSystemPrompt(),
          user: "Appunti in foto: estrai i task.",
          schema: AI_TASKS_SCHEMA,
          schemaName: "task_list_photo",
          image: dataUrl
        });
        if (flow !== aiFlowId) return;
        const tasks = Array.isArray(out.tasks) ? out.tasks.filter((t) => t && t.title) : [];
        if (!tasks.length) {
          document.getElementById("modalBody").innerHTML = aiErrorHtml("Non ho trovato azioni nella foto. Prova con più luce o un'inquadratura più vicina.");
          document.getElementById("modalFooter").innerHTML = `<button type="button" class="btn btn-primary btn-sm" id="cancelModalBtn">Chiudi</button>`;
          document.getElementById("cancelModalBtn").addEventListener("click", closeModal);
          return;
        }
        showAiAddPreview(tasks, "");
      } catch (err) {
        if (flow !== aiFlowId) return;
        document.getElementById("modalBody").innerHTML = aiErrorHtml(err.message);
        document.getElementById("modalFooter").innerHTML = `<button type="button" class="btn btn-primary btn-sm" id="cancelModalBtn">Chiudi</button>`;
        document.getElementById("cancelModalBtn").addEventListener("click", closeModal);
      }
    }

    /* =========================================================================
       IMPORTA ELENCO (INCOLLA)
       ========================================================================= */
    const BATCH_PROMPT = [
      "Ti incollo un elenco di attività prese da una riunione, un'email o un documento.",
      "Trasformalo in righe di testo con queste colonne, separate da una barra verticale ( | ):",
      "Titolo | Priorità | Responsabili | Azione",
      "",
      "Regole:",
      "- Titolo: breve, inizia con un verbo o con il nome dell'iniziativa. Max 120 caratteri.",
      "- Priorità: solo Alta, Media o Bassa. Se non è indicata, usa Media.",
      "- Responsabili: nomi separati da virgola. Lascia vuoto se non ci sono.",
      "- Azione: il primo passo concreto o il contesto utile, in una frase. Lascia vuoto se non serve.",
      "- Non aggiungere intestazioni, numeri elenco, commenti o righe vuote: solo le righe dei task.",
      "- Non inventare responsabili, priorità o dettagli.",
      "",
      "Elenco da trasformare:",
      "[incolla qui il testo]"
    ].join("\n");

    const BATCH_PRIO = { alta: "high", high: "high", media: "medium", medium: "medium", bassa: "low", low: "low", "": "medium" };

    function normTitle(s) {
      return String(s)
        .toLowerCase()
        .normalize("NFD")
        .replace(/[\u0300-\u036f]/g, "")
        .replace(/[^a-z0-9 ]/g, " ")
        .replace(/\s+/g, " ")
        .trim();
    }

    function parseBatchText(text) {
      const existing = new Set(state.tasks.map((t) => normTitle(t.title)));
      const inBatch = new Set();
      const rows = [];
      text.split(/\r?\n/).forEach((raw, idx) => {
        if (!raw.trim()) return;
        const cells = (raw.includes("\t") ? raw.split("\t") : raw.split("|")).map((c) => c.trim());
        if (idx === 0 && /^(titolo|task)$/i.test(cells[0] || "")) return;
        const title = cells[0] || "";
        const prio = BATCH_PRIO[(cells[1] || "").toLowerCase()];
        const owners = cells[2] || "";
        const action = cells[3] || "";
        const notes = [owners && `Responsabili: ${owners}`, action && `Azione: ${action}`].filter(Boolean).join("\n");
        let status = "ok";
        let reason = "";
        if (!title) {
          status = "error";
          reason = "titolo mancante";
        } else if (!prio) {
          status = "error";
          reason = `priorità "${cells[1]}" non riconosciuta`;
        } else {
          const n = normTitle(title);
          if (existing.has(n) || inBatch.has(n)) {
            status = "dup";
            reason = "già presente";
          }
          inBatch.add(n);
        }
        rows.push({ line: idx + 1, title, priority: prio || "medium", notes, status, reason });
      });
      return rows;
    }

    function openBatchImportModal() {
      const lists = state.lists.filter((l) => !l.archived);
      const current = getActiveList();
      openModal({
        title: "Importa elenco di task",
        bodyHtml: `
          <div class="form-field">
            <label class="form-label" for="batchList">Lista di destinazione</label>
            <select id="batchList" class="select">
              ${lists.map((l) => `<option value="${escapeHtml(l.id)}" ${current && current.id === l.id ? "selected" : ""}>${escapeHtml(l.emoji || "📌")} ${escapeHtml(l.name)}</option>`).join("")}
            </select>
          </div>
          <div class="ai-note">
            <strong>Come funziona</strong><br />
            Una riga per task. Colonne in quest'ordine: <strong>Titolo · Priorità · Responsabili · Azione</strong>.
            Le ultime due sono facoltative. Puoi separare le colonne con il tab (copiando da Excel o Fogli Google)
            oppure con la barra verticale <code>|</code>. Priorità: Alta, Media o Bassa.
            Una riga "Titolo" in cima viene ignorata. I task già presenti vengono saltati.
            <br /><br />
            Esempio:<br />
            <code>Scegliere la nuova banca | Alta | Nicola | Portarla nella call di mercoledì</code>
          </div>
          <div class="form-field">
            <label class="form-label" for="batchText">Incolla qui l'elenco</label>
            <textarea id="batchText" class="textarea" rows="8" placeholder="Titolo | Priorità | Responsabili | Azione"></textarea>
          </div>
          <details>
            <summary class="form-hint" style="cursor:pointer;">Prompt per trasformare un testo libero con l'AI</summary>
            <textarea class="textarea" rows="10" readonly style="margin-top:8px; font-size:0.8rem;">${escapeHtml(BATCH_PROMPT)}</textarea>
          </details>
          <div id="batchPreview"></div>
        `,
        footerHtml: `
          <button type="button" class="btn btn-ghost btn-sm" id="cancelModalBtn" style="margin-right:auto;">Annulla</button>
          <button type="button" class="btn btn-secondary btn-sm" id="batchPreviewBtn">Anteprima</button>
          <button type="button" class="btn btn-primary btn-sm" id="batchApplyBtn" disabled>Aggiungi</button>
        `
      });
      document.querySelector(".modal-card").classList.add("wide");
      document.getElementById("cancelModalBtn").addEventListener("click", closeModal);

      let rows = [];
      document.getElementById("batchPreviewBtn").addEventListener("click", () => {
        const text = document.getElementById("batchText").value;
        rows = parseBatchText(text);
        const ok = rows.filter((r) => r.status === "ok");
        const preview = document.getElementById("batchPreview");
        if (!rows.length) {
          preview.innerHTML = aiErrorHtml("Non ho trovato righe da importare.");
        } else {
          const label = { ok: "Nuovo", dup: "Già presente", error: "Errore" };
          preview.innerHTML = `
            <p class="form-hint" style="margin:6px 0;">${ok.length} da aggiungere · ${rows.filter((r) => r.status === "dup").length} già presenti · ${rows.filter((r) => r.status === "error").length} con errori</p>
            <div class="batch-list">
              ${rows
                .map(
                  (r) => `
                <div class="batch-row ${r.status}">
                  <span class="batch-status">${label[r.status]}</span>
                  <span class="batch-title">${escapeHtml(r.title || "(vuoto)")}</span>
                  <span class="batch-meta">${escapeHtml(PRIO_LABEL[r.priority])}${r.reason ? " · " + escapeHtml(r.reason) : ""}</span>
                </div>`
                )
                .join("")}
            </div>`;
        }
        const applyBtn = document.getElementById("batchApplyBtn");
        applyBtn.disabled = ok.length === 0;
        applyBtn.textContent = ok.length === 1 ? "Aggiungi 1 task" : `Aggiungi ${ok.length} task`;
      });

      document.getElementById("batchApplyBtn").addEventListener("click", () => {
        const listId = document.getElementById("batchList").value;
        const toAdd = rows.filter((r) => r.status === "ok");
        if (!toAdd.length) return;
        toAdd.forEach((r) => {
          state.tasks.push(makeTask({ listId, title: r.title, notes: r.notes, priority: r.priority }));
        });
        uiState.activeListId = listId;
        uiState.archiveView = false;
        uiState.smartView = null;
        persistLocal();
        closeModal();
        renderAll();
        showToast(`${toAdd.length} task importati`, "📥", undoAction());
      });
    }

    /* =========================================================================
       SELEZIONE MULTIPLA
       ========================================================================= */
    function renderBulkBar() {
      const bar = document.getElementById("bulkBar");
      const toggle = document.getElementById("toggleSelectModeBtn");
      if (toggle) toggle.classList.toggle("is-open", uiState.selectMode);
      if (!bar) return;
      if (!uiState.selectMode) {
        bar.hidden = true;
        bar.innerHTML = "";
        return;
      }
      const n = uiState.selectedTaskIds.size;
      const none = n === 0;
      bar.hidden = false;
      bar.innerHTML = `
        <span class="bulk-count">${n} selezionati</span>
        <button type="button" class="btn btn-ghost btn-sm" data-bulk="all">Tutti i visibili</button>
        <select class="select bulk-select" data-bulk-prio aria-label="Imposta priorità" ${none ? "disabled" : ""}>
          <option value="">Priorità…</option>
          <option value="high">🔴 Alta</option>
          <option value="medium">🟡 Media</option>
          <option value="low">🟢 Bassa</option>
        </select>
        <button type="button" class="btn btn-secondary btn-sm" data-bulk="today" ${none ? "disabled" : ""}>📅 Scadenza oggi</button>
        <button type="button" class="btn btn-secondary btn-sm" data-bulk="archive" ${none ? "disabled" : ""}>📦 Archivia</button>
        <button type="button" class="btn btn-danger-soft btn-sm" data-bulk="delete" ${none ? "disabled" : ""}>🗑️ Elimina</button>
        <button type="button" class="btn btn-ai btn-sm" data-bulk="ai">✨ Ottimizza con AI</button>
        <button type="button" class="btn btn-ghost btn-sm" data-bulk="close">Chiudi</button>
      `;
    }

    function handleBulk(action, value) {
      if (action === "all") {
        uiState.selectedTaskIds = new Set(uiState.visibleTaskIds);
        renderBoard();
        return;
      }
      if (action === "close") {
        uiState.selectMode = false;
        uiState.selectedTaskIds = new Set();
        renderBoard();
        return;
      }
      if (action === "ai") {
        openAiOptimizeModal();
        return;
      }
      const ids = new Set(uiState.selectedTaskIds);
      const targets = state.tasks.filter((t) => ids.has(t.id));
      if (!targets.length) return;
      let msg = "";
      if (action === "today") {
        targets.forEach((t) => { if (!t.completed) t.dueDate = todayIso(); });
        msg = "Scadenza impostata a oggi";
      } else if (action === "priority") {
        targets.forEach((t) => { t.priority = value; });
        msg = "Priorità aggiornata";
      } else if (action === "archive") {
        targets.forEach((t) => { t.archived = true; });
        msg = "Task archiviati";
      } else if (action === "delete") {
        state.tasks = state.tasks.filter((t) => !ids.has(t.id));
        msg = "Task eliminati";
      } else {
        return;
      }
      uiState.selectedTaskIds = new Set();
      persistLocal();
      renderAll();
      showToast(`${msg} (${targets.length})`, "✅", undoAction());
    }

    /* =========================================================================
       OTTIMIZZA CON AI: titoli, priorità, date, promemoria, checklist, tag
       ========================================================================= */
    const AI_OPTIMIZE_CHUNK = 15;
    const AI_OPTIMIZE_SCHEMA = {
      type: "object",
      additionalProperties: false,
      required: ["items"],
      properties: {
        items: {
          type: "array",
          items: {
            type: "object",
            additionalProperties: false,
            required: ["id", "title", "priority", "dueDate", "remindAt", "checklist", "tags", "reason"],
            properties: {
              id: { type: "string" },
              title: { type: "string" },
              priority: { type: "string", enum: ["high", "medium", "low"] },
              dueDate: { type: "string", description: "YYYY-MM-DD oppure stringa vuota" },
              remindAt: { type: "string", description: "YYYY-MM-DDTHH:MM oppure stringa vuota" },
              checklist: { type: "array", items: { type: "string" } },
              tags: { type: "array", items: { type: "string" } },
              reason: { type: "string" }
            }
          }
        }
      }
    };

    function optimizeScopeIds() {
      const open = (t) => !t.archived && !t.completed;
      const selected = state.tasks.filter((t) => uiState.selectedTaskIds.has(t.id) && open(t));
      if (selected.length) return selected.map((t) => t.id);
      if (uiState.smartView === "today") return todayTasks().map((t) => t.id);
      const list = getActiveList();
      if (!list) return [];
      return state.tasks.filter((t) => open(t) && t.listId === list.id).map((t) => t.id);
    }

    function openAiOptimizeModal() {
      const ids = optimizeScopeIds();
      if (!ids.length) {
        showToast("Non ci sono task aperti da sistemare", "🎉");
        return;
      }
      requireAi(() => runAiOptimize(ids));
    }

    function optimizePayload(t) {
      return {
        id: t.id,
        lista: listNameOf(t.listId),
        titolo: t.title,
        priorita: t.priority,
        scadenza: t.dueDate || "",
        promemoria: t.remindAt || "",
        tag: (t.tagIds || []).map((id) => getTagById(id)?.name).filter(Boolean),
        note: String(t.notes || "").slice(0, 400),
        checklist: (t.checklist || []).map((c) => c.text)
      };
    }

    async function runAiOptimize(ids) {
      const flow = ++aiFlowId;
      const byId = new Map(state.tasks.map((t) => [t.id, t]));
      const tasks = ids.map((id) => byId.get(id)).filter(Boolean);
      const chunks = [];
      for (let i = 0; i < tasks.length; i += AI_OPTIMIZE_CHUNK) chunks.push(tasks.slice(i, i + AI_OPTIMIZE_CHUNK));
      const results = [];

      openModal({
        title: "✨ Sistemo i task con AI",
        bodyHtml: aiSpinnerHtml(`Preparo ${tasks.length} task…`),
        footerHtml: `<button type="button" class="btn btn-ghost btn-sm" id="cancelModalBtn">Annulla</button>`
      });
      document.getElementById("cancelModalBtn").addEventListener("click", closeModal);

      const tagNames = state.tags.map((t) => t.name);
      const system = [
        "Sei un assistente che sistema i task di una todo list personale, in italiano.",
        `Adesso è ${todayLabel()}, ore ${new Date().toLocaleTimeString("it-IT", { hour: "2-digit", minute: "2-digit" })}. Data di oggi: ${todayIso()}. Fuso orario Europe/Rome.`,
        "Ricevi una lista di task. Restituisci UN elemento per ogni task, con lo stesso id.",
        "Regole:",
        "- title: riscrivi il titolo in modo breve e chiaro (massimo 70 caratteri), iniziando con un verbo all'infinito o con il nome dell'iniziativa. Mantieni codici e numerazioni (es. 'A1 ·'). Non cambiare il significato.",
        "- priority: 'high' se urgente, bloccante o con scadenza vicina; 'low' se è lungo termine o 'quando c'è tempo'; altrimenti 'medium'.",
        "- dueDate: formato YYYY-MM-DD. Imposta una data solo se il testo o le note indicano un riferimento temporale chiaro (es. 'entro venerdì', 'entro fine mese'), calcolandola da oggi. Non inventare date. Se non c'è nulla da cambiare, restituisci la scadenza attuale.",
        "- remindAt: formato YYYY-MM-DDTHH:MM, solo se il testo chiede di essere ricordato in un momento preciso. Deve precedere la scadenza. Altrimenti restituisci il promemoria attuale.",
        "- checklist: se nelle note ci sono azioni o punti da fare, elencali come voci brevi (massimo 8). Altrimenti restituisci la checklist attuale. Non copiare frasi di contesto.",
        `- tags: da 0 a 3 tag scelti SOLO tra questi esistenti: ${JSON.stringify(tagNames)}. Non crearne di nuovi.`,
        "- reason: una frase su cosa hai cambiato e perché. Scrivi 'Nessuna modifica' se il task è già a posto.",
        "Non modificare le note e non inventare informazioni."
      ].join("\n");

      try {
        for (let i = 0; i < chunks.length; i++) {
          if (flow !== aiFlowId) return;
          document.getElementById("modalBody").innerHTML = aiSpinnerHtml(
            `Blocco ${i + 1} di ${chunks.length}: ${chunks[i].length} task…`
          );
          const out = await callAi({
            system,
            user: JSON.stringify(chunks[i].map(optimizePayload)),
            schema: AI_OPTIMIZE_SCHEMA,
            schemaName: "task_optimize"
          });
          results.push(...(Array.isArray(out.items) ? out.items : []));
        }
        if (flow !== aiFlowId) return;
        showOptimizePreview(results, byId);
      } catch (err) {
        if (flow !== aiFlowId) return;
        document.getElementById("modalBody").innerHTML = aiErrorHtml(err.message);
        document.getElementById("modalFooter").innerHTML = `
          <button type="button" class="btn btn-ghost btn-sm" id="cancelModalBtn">Chiudi</button>
          <button type="button" class="btn btn-primary btn-sm" id="aiRetryBtn">Riprova</button>`;
        document.getElementById("cancelModalBtn").addEventListener("click", closeModal);
        document.getElementById("aiRetryBtn").addEventListener("click", () => runAiOptimize(ids));
      }
    }

    function showOptimizePreview(items, byId) {
      const tagIdByName = new Map(state.tags.map((t) => [String(t.name).toLowerCase(), t.id]));
      const rows = [];

      items.forEach((it) => {
        const t = byId.get(it.id);
        if (!t) return;
        const title = String(it.title || "").trim() || t.title;
        const prio = PRIORITIES.includes(it.priority) ? it.priority : t.priority;
        const due = ISO_DATE_RE.test(it.dueDate || "") ? it.dueDate : t.dueDate || "";
        const remind = ISO_DATETIME_RE.test(it.remindAt || "") ? it.remindAt : t.remindAt || "";
        const oldLines = (t.checklist || []).map((c) => c.text);
        const newLines = (it.checklist || []).map((x) => String(x).trim()).filter(Boolean);
        const lines = newLines.length ? newLines : oldLines;
        const suggestedTagIds = (it.tags || []).map((n) => tagIdByName.get(String(n).toLowerCase())).filter(Boolean);
        const oldTags = t.tagIds || [];
        const tagIds = [...new Set([...oldTags, ...suggestedTagIds])];

        const changed =
          title !== t.title ||
          prio !== t.priority ||
          due !== (t.dueDate || "") ||
          remind !== (t.remindAt || "") ||
          lines.join("\n") !== oldLines.join("\n") ||
          tagIds.length !== oldTags.length;
        if (!changed) return;

        const tagPills = state.tags
          .map((tag) => {
            const on = tagIds.includes(tag.id);
            return `<button type="button" class="tag-pill selectable ${on ? "selected" : ""}" data-ai-tag="${escapeHtml(tag.id)}"
              style="background:${hexToRgba(tag.color, 0.16)}; color:${escapeHtml(tag.color)}; border-color:${hexToRgba(tag.color, 0.4)};">#${escapeHtml(tag.name)}</button>`;
          })
          .join("");
        const prioOptions = PRIORITIES.map(
          (p) => `<option value="${p}" ${prio === p ? "selected" : ""}>${{ high: "🔴 Alta", medium: "🟡 Media", low: "🟢 Bassa" }[p]}</option>`
        ).join("");
        const before = [PRIO_LABEL[t.priority], t.dueDate ? `scad. ${t.dueDate}` : "", t.remindAt ? `🔔 ${t.remindAt.replace("T", " ")}` : ""]
          .filter(Boolean)
          .join(" · ");

        rows.push(`
          <div class="ai-row" data-opt-id="${escapeHtml(t.id)}">
            <input type="checkbox" class="ai-row-check" checked aria-label="Applica questa modifica" />
            <div class="ai-row-body">
              <div class="ai-old">Prima: ${escapeHtml(t.title)} · ${escapeHtml(before)}</div>
              <input type="text" class="input ai-row-title" value="${escapeHtml(title)}" aria-label="Titolo" />
              <div class="ai-row-meta">
                <select class="select ai-row-prio" aria-label="Priorità">${prioOptions}</select>
                <input type="date" class="input ai-row-due" value="${escapeHtml(due)}" aria-label="Scadenza" />
                <input type="datetime-local" class="input ai-row-remind" value="${escapeHtml(remind)}" aria-label="Promemoria" />
              </div>
              <div class="tags-selector">${tagPills}</div>
              <textarea class="textarea ai-row-checklist" rows="${Math.min(6, Math.max(1, lines.length))}" aria-label="Checklist, una voce per riga" placeholder="Checklist, una voce per riga">${escapeHtml(lines.join("\n"))}</textarea>
              ${it.reason ? `<div class="form-hint">${escapeHtml(it.reason)}</div>` : ""}
            </div>
          </div>`);
      });

      const unchanged = items.length - rows.length;
      const body = document.getElementById("modalBody");
      const footer = document.getElementById("modalFooter");
      document.querySelector(".modal-card").classList.add("wide");

      if (!rows.length) {
        body.innerHTML = `<p class="ai-plan-summary">L'AI non ha trovato modifiche utili: i task sono già a posto.</p>`;
        footer.innerHTML = `<button type="button" class="btn btn-primary btn-sm" id="cancelModalBtn">Chiudi</button>`;
        document.getElementById("cancelModalBtn").addEventListener("click", closeModal);
        return;
      }

      document.getElementById("modalTitle").textContent = `✨ ${rows.length} task da aggiornare`;
      body.innerHTML = `
        <p class="form-hint" style="margin:0;">Controlla e correggi. Togli la spunta alle modifiche che non vuoi. Ci sono ${unchanged} task già a posto, non li tocco.</p>
        <div class="ai-rows">${rows.join("")}</div>`;
      footer.innerHTML = `
        <button type="button" class="btn btn-ghost btn-sm" id="cancelModalBtn" style="margin-right:auto;">Annulla</button>
        <button type="button" class="btn btn-primary btn-sm" id="aiOptimizeApplyBtn"></button>`;

      const applyBtn = document.getElementById("aiOptimizeApplyBtn");
      const updateCount = () => {
        const n = body.querySelectorAll(".ai-row-check:checked").length;
        applyBtn.textContent = n === 1 ? "Applica 1 modifica" : `Applica ${n} modifiche`;
        applyBtn.disabled = n === 0;
        body.querySelectorAll(".ai-row").forEach((r) => r.classList.toggle("off", !r.querySelector(".ai-row-check").checked));
      };
      body.querySelectorAll(".ai-row-check").forEach((c) => c.addEventListener("change", updateCount));
      body.querySelectorAll("[data-ai-tag]").forEach((b) => b.addEventListener("click", () => b.classList.toggle("selected")));
      updateCount();

      document.getElementById("cancelModalBtn").addEventListener("click", closeModal);
      applyBtn.addEventListener("click", () => {
        let n = 0;
        body.querySelectorAll(".ai-row").forEach((r) => {
          if (!r.querySelector(".ai-row-check").checked) return;
          const t = byId.get(r.dataset.optId);
          if (!t) return;
          const newTitle = r.querySelector(".ai-row-title").value.trim();
          if (newTitle) t.title = newTitle;
          t.priority = r.querySelector(".ai-row-prio").value;
          const dueVal = r.querySelector(".ai-row-due").value;
          t.dueDate = ISO_DATE_RE.test(dueVal) ? dueVal : "";
          const remindVal = r.querySelector(".ai-row-remind").value;
          const newRemind = ISO_DATETIME_RE.test(remindVal) ? remindVal : "";
          if (newRemind !== (t.remindAt || "")) t.notifiedFor = "";
          t.remindAt = newRemind;
          if (newRemind) ensureNotifPermission();
          t.checklist = parseChecklistText(r.querySelector(".ai-row-checklist").value, t.checklist || []);
          t.tagIds = [...r.querySelectorAll("[data-ai-tag].selected")].map((b) => b.dataset.aiTag);
          n++;
        });
        persistLocal();
        closeModal();
        renderAll();
        showToast(`${n} ${n === 1 ? "task aggiornato" : "task aggiornati"} con AI`, "✨", undoAction());
      });
    }

    /* =========================================================================
       AVVIO APPLICAZIONE
       ========================================================================= */
    document.addEventListener("DOMContentLoaded", async () => {
      initUxHelpers();
      initTheme();
      startClock();
      await syncFromServer();
      loadInitialState();
      lastSnapshot = JSON.stringify(state);
      bindEvents();
      bindSimplifiedViewEvents();
      bindSmartFeatureEvents();
      bindAiEvents();
      renderAll();
      checkReminders();
      setInterval(checkReminders, 30000);
    });
