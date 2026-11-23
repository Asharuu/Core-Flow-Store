</main>
  </div>
  <footer class="site-footer">
    <div class="site-footer__inner mono">
      <div>
        <strong>CORE-FLOW STORE</strong> · Sistem Operasional Toko
      </div>
      <div style="color: var(--color-paper-3);">
        &copy; <?= date('Y') ?> Core-Flow Store
      </div>
    </div>
  </footer>

  <script>
  (function () {
    const selects = document.querySelectorAll('select.form-control, select.sidebar-role-select');
    if (!selects.length) return;

    const instances = [];

    function closeAll(exceptWrapper) {
      instances.forEach(function (inst) {
        if (inst.wrapper !== exceptWrapper) {
          inst.close(false);
        }
      });
    }

    function createSvgIcon(pathD, className) {
      const svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
      svg.setAttribute('viewBox', '0 0 16 16');
      svg.setAttribute('fill', 'none');
      svg.setAttribute('aria-hidden', 'true');
      if (className) svg.setAttribute('class', className);
      const path = document.createElementNS('http://www.w3.org/2000/svg', 'path');
      path.setAttribute('d', pathD);
      path.setAttribute('stroke', 'currentColor');
      path.setAttribute('stroke-width', '2.5');
      path.setAttribute('stroke-linecap', 'square');
      svg.appendChild(path);
      return svg;
    }

    selects.forEach(function (select, idx) {
      if (select.dataset.neoSelectInit === '1' || select.multiple || select.size > 1) return;
      select.dataset.neoSelectInit = '1';

      const baseId = select.id || ('neo-select-' + idx);
      const wrapper = document.createElement('div');
      wrapper.className = 'neo-select';
      if (select.classList.contains('sidebar-role-select')) {
        wrapper.classList.add('neo-select--sidebar');
      }

      select.parentNode.insertBefore(wrapper, select);
      wrapper.appendChild(select);
      select.classList.add('neo-select__native');
      select.tabIndex = -1;
      select.setAttribute('aria-hidden', 'true');

      const trigger = document.createElement('button');
      trigger.type = 'button';
      trigger.className = 'neo-select__trigger';
      trigger.id = baseId + '__trigger';
      trigger.setAttribute('aria-haspopup', 'listbox');
      trigger.setAttribute('aria-expanded', 'false');

      const valueSpan = document.createElement('span');
      valueSpan.className = 'neo-select__value';
      const caretSpan = document.createElement('span');
      caretSpan.className = 'neo-select__caret';
      caretSpan.setAttribute('aria-hidden', 'true');
      caretSpan.appendChild(createSvgIcon('M3 6l5 5 5-5'));

      trigger.appendChild(valueSpan);
      trigger.appendChild(caretSpan);

      const label = select.id ? document.querySelector('label[for="' + CSS.escape(select.id) + '"]') : null;
      if (label) {
        label.setAttribute('for', trigger.id);
      } else if (select.getAttribute('aria-label')) {
        trigger.setAttribute('aria-label', select.getAttribute('aria-label'));
      }

      const menu = document.createElement('ul');
      menu.className = 'neo-select__menu';
      menu.id = baseId + '__menu';
      menu.setAttribute('role', 'listbox');
      menu.tabIndex = -1;
      menu.hidden = true;
      trigger.setAttribute('aria-controls', menu.id);

      const optionNodes = [];
      let activeIdx = -1;
      let typeBuffer = '';
      let typeTimer = null;

      function appendOptionNode(opt) {
        const optIdx = Array.prototype.indexOf.call(select.options, opt);
        const li = document.createElement('li');
        li.className = 'neo-select__option';
        li.id = baseId + '__opt-' + optIdx;
        li.setAttribute('role', 'option');
        li.dataset.optionIndex = String(optIdx);
        if (opt.disabled) {
          li.setAttribute('aria-disabled', 'true');
        }

        const textSpan = document.createElement('span');
        textSpan.textContent = opt.textContent.trim();
        li.appendChild(textSpan);
        li.appendChild(createSvgIcon('M3 8.5l3.2 3.2L13 4.8', 'neo-select__check'));

        menu.appendChild(li);
        optionNodes.push(li);
      }

      Array.prototype.forEach.call(select.children, function (child) {
        if (child.tagName === 'OPTGROUP') {
          const groupLi = document.createElement('li');
          groupLi.className = 'neo-select__group';
          groupLi.setAttribute('role', 'presentation');
          groupLi.textContent = child.label;
          menu.appendChild(groupLi);
          Array.prototype.forEach.call(child.children, function (opt) {
            if (opt.tagName === 'OPTION') appendOptionNode(opt);
          });
        } else if (child.tagName === 'OPTION') {
          appendOptionNode(child);
        }
      });

      wrapper.appendChild(trigger);
      wrapper.appendChild(menu);

      function isEnabledOption(li) {
        return li && li.getAttribute('aria-disabled') !== 'true';
      }

      function syncFromSelect() {
        trigger.disabled = select.disabled;
        const selectedOpt = select.options[select.selectedIndex] || null;
        valueSpan.textContent = selectedOpt ? selectedOpt.textContent.trim() : 'Pilih opsi';

        optionNodes.forEach(function (li) {
          const isSelected = Number(li.dataset.optionIndex) === select.selectedIndex;
          li.setAttribute('aria-selected', isSelected ? 'true' : 'false');
        });
      }

      function setHighlight(nextPos) {
        if (!optionNodes.length) return;
        optionNodes.forEach(function (li) { li.classList.remove('is-active'); });
        if (nextPos < 0 || nextPos >= optionNodes.length || !isEnabledOption(optionNodes[nextPos])) {
          activeIdx = -1;
          trigger.removeAttribute('aria-activedescendant');
          return;
        }
        activeIdx = nextPos;
        const li = optionNodes[activeIdx];
        li.classList.add('is-active');
        trigger.setAttribute('aria-activedescendant', li.id);
        li.scrollIntoView({ block: 'nearest' });
      }

      function findEnabledIndex(startPos, step) {
        let pos = startPos;
        while (pos >= 0 && pos < optionNodes.length) {
          if (isEnabledOption(optionNodes[pos])) return pos;
          pos += step;
        }
        return -1;
      }

      function openMenu(targetPos) {
        if (select.disabled) return;
        closeAll(wrapper);

        const rect = trigger.getBoundingClientRect();
        const spaceBelow = window.innerHeight - rect.bottom - 12;
        const spaceAbove = rect.top - 12;
        const dropUp = spaceBelow < 220 && spaceAbove > spaceBelow;
        const available = dropUp ? spaceAbove : spaceBelow;

        wrapper.classList.toggle('is-dropup', dropUp);
        menu.style.maxHeight = Math.min(280, Math.max(140, Math.floor(available))) + 'px';
        wrapper.classList.add('is-open');
        menu.hidden = false;
        trigger.setAttribute('aria-expanded', 'true');

        let initialPos = typeof targetPos === 'number'
          ? targetPos
          : optionNodes.findIndex(function (li) {
              return Number(li.dataset.optionIndex) === select.selectedIndex && isEnabledOption(li);
            });
        if (initialPos === -1) {
          initialPos = findEnabledIndex(0, 1);
        }
        setHighlight(initialPos);
      }

      function closeMenu(restoreFocus) {
        if (!wrapper.classList.contains('is-open')) return;
        wrapper.classList.remove('is-open', 'is-dropup');
        menu.hidden = true;
        trigger.setAttribute('aria-expanded', 'false');
        setHighlight(-1);
        if (restoreFocus) {
          trigger.focus();
        }
      }

      function commitOption(li) {
        if (!isEnabledOption(li)) return;
        const optIdx = Number(li.dataset.optionIndex);
        const changed = select.selectedIndex !== optIdx;
        select.selectedIndex = optIdx;
        syncFromSelect();
        closeMenu(true);
        if (changed) {
          select.dispatchEvent(new Event('change', { bubbles: true }));
        }
      }

      trigger.addEventListener('click', function () {
        if (wrapper.classList.contains('is-open')) {
          closeMenu(false);
        } else {
          openMenu();
        }
      });

      trigger.addEventListener('keydown', function (e) {
        const isOpen = wrapper.classList.contains('is-open');

        if (!isOpen) {
          if (e.key === 'ArrowDown' || e.key === 'ArrowUp' || e.key === 'Enter' || e.key === ' ') {
            e.preventDefault();
            openMenu();
          }
          return;
        }

        if (e.key === 'ArrowDown') {
          e.preventDefault();
          const next = findEnabledIndex(activeIdx + 1, 1);
          if (next !== -1) setHighlight(next);
        } else if (e.key === 'ArrowUp') {
          e.preventDefault();
          const prev = findEnabledIndex((activeIdx === -1 ? optionNodes.length : activeIdx) - 1, -1);
          if (prev !== -1) setHighlight(prev);
        } else if (e.key === 'Home') {
          e.preventDefault();
          const first = findEnabledIndex(0, 1);
          if (first !== -1) setHighlight(first);
        } else if (e.key === 'End') {
          e.preventDefault();
          const last = findEnabledIndex(optionNodes.length - 1, -1);
          if (last !== -1) setHighlight(last);
        } else if (e.key === 'Enter' || e.key === ' ') {
          e.preventDefault();
          if (activeIdx !== -1) commitOption(optionNodes[activeIdx]);
        } else if (e.key === 'Escape') {
          e.preventDefault();
          closeMenu(true);
        } else if (e.key === 'Tab') {
          closeMenu(false);
        } else if (e.key.length === 1 && !e.ctrlKey && !e.metaKey && !e.altKey) {
          typeBuffer += e.key.toLowerCase();
          clearTimeout(typeTimer);
          typeTimer = setTimeout(function () { typeBuffer = ''; }, 500);
          const matchIdx = optionNodes.findIndex(function (li) {
            return isEnabledOption(li) && li.textContent.trim().toLowerCase().startsWith(typeBuffer);
          });
          if (matchIdx !== -1) setHighlight(matchIdx);
        }
      });

      menu.addEventListener('mousemove', function (e) {
        const li = e.target.closest('.neo-select__option');
        if (!li || !isEnabledOption(li)) return;
        const pos = optionNodes.indexOf(li);
        if (pos !== -1 && pos !== activeIdx) {
          setHighlight(pos);
        }
      });

      menu.addEventListener('click', function (e) {
        const li = e.target.closest('.neo-select__option');
        if (li) commitOption(li);
      });

      select.addEventListener('neo-select:sync', syncFromSelect);
      select.addEventListener('change', syncFromSelect);
      select.addEventListener('invalid', function (e) {
        e.preventDefault();
        trigger.focus();
        openMenu();
      });
      if (select.form) {
        select.form.addEventListener('reset', function () {
          setTimeout(syncFromSelect, 0);
        });
      }

      syncFromSelect();
      instances.push({ wrapper: wrapper, close: closeMenu });
    });

    document.addEventListener('click', function (e) {
      if (!e.target.closest('.neo-select')) {
        closeAll(null);
      }
    });

    window.addEventListener('resize', function () {
      closeAll(null);
    });
  })();
  </script>
</body>
</html>
