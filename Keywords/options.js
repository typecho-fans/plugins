class KeywordItems {
    #form;
    #textarea;
    #items;
    #wrapper;
    #description;
    constructor() {
        this.#form = document.querySelector('[role=form] form');
        if (!this.#form) {
            console.error('Could not find form');
            return;
        }

        this.#textarea = this.#form.querySelector('textarea[name="keywords"]');
        if (!this.#textarea) {
            console.error('Could not find input[name="keywords"]');
            return;
        }

        this.#textarea.style.display = 'none';
        this.#description = this.#textarea.nextElementSibling;
        this.#description.style.display = 'none';
        this.#items = this.#formatData(this.#textarea.value);
        this.#wrapper = document.createElement('ul');
        this.#wrapper.id = 'keywords-items'
        this.#description.after(this.#wrapper);
        this.toggleButton = document.createElement('button');
        this.toggleButton.id = "toggle-keywords-textarea";
        this.toggleButton.type = 'button';
        this.toggleButton.innerHTML = '显示输入框';
        this.toggleButton.setAttribute("trigger", "toggle");
        this.toggleButton.addEventListener('click', (event) => this.handleEvent(event));
        this.#textarea.previousElementSibling.id = "keywords-label";
        this.#textarea.previousElementSibling.appendChild(this.toggleButton);
        this.#render();
    }

    #formatData(value) {
        const lines = value.split(/\r?\n/);
        const items = [];
        for (let line of lines) {
            line = line.trim();
            if (line.length > 0) {
                line = line.replace(/\s+\|\s+/g, '|'); // 去除分隔符前后的空白
                let arr = line.split('|');
                items.push({
                    key: arr[0],
                    url: arr[1] || '',
                    opt: arr[2] || ''
                });
            }
        }
        return items;
    }

    #render() {
        this.#wrapper.innerHTML = '';
        if (this.#items.length) {
            for (let item of this.#items) {
                this.#wrapper.appendChild(this.#createItemDom(item));
            }
        } else {
            this.#wrapper.appendChild(this.#createItemDom({}));
        }
    }

    #createItemDom(data) {
        const li = document.createElement('li');
        const keyLabel = document.createElement('label');
        keyLabel.innerHTML = "关键字"
        const keyInput = document.createElement('input');
        keyInput.type = "text";
        keyInput.name = "key";
        keyInput.value = data.key || '';
        if (!keyInput.value)
            keyInput.classList.add("empty-value");
        const urlLabel = document.createElement('label');
        urlLabel.innerHTML = "链接"
        const urlInput = document.createElement('input');
        urlInput.name = "url";
        urlInput.type = "text";
        urlInput.value = data.url || '';
        urlInput.pattern = "^(http|https|ftp|ftps)://.*$";
        if (!urlInput.value)
            urlInput.classList.add("empty-value");
        const optLabel = document.createElement('label');
        optLabel.innerHTML = "链接选项"
        const optInput = document.createElement('select');
        optInput.name = "opt";
        const optEmpty = document.createElement('option');
        optEmpty.value = "";
        optEmpty.innerHTML = "无"
        const opt1 = document.createElement('option');
        opt1.value = "n";
        opt1.innerHTML = "nofollow"
        const opt2 = document.createElement('option');
        opt2.value = "e";
        opt2.innerHTML = "external nofollow"
        const opt3 = document.createElement('option');
        opt3.value = "b";
        opt3.innerHTML = "本窗口打开";
        optInput.appendChild(optEmpty);
        optInput.appendChild(opt1);
        optInput.appendChild(opt2);
        optInput.appendChild(opt3);
        optInput.value = data.opt;

        const del = document.createElement('button');
        del.type = "button";
        del.setAttribute("trigger", "del");
        del.innerHTML = "➖";
        const add = document.createElement('button');
        add.type = "button";
        add.setAttribute("trigger", "add");
        add.innerHTML = "➕";

        li.appendChild(keyLabel);
        li.appendChild(keyInput);
        li.appendChild(urlLabel);
        li.appendChild(urlInput);
        li.appendChild(optLabel);
        li.appendChild(optInput);
        li.appendChild(add);
        li.appendChild(del);

        li.querySelectorAll('input').forEach(input => {
            input.addEventListener('change', (event) => debounce(this.handleEvent(event), 500));
            input.addEventListener('input', (event) => debounce(this.handleEvent(event), 500));
        });
        li.querySelectorAll('select').forEach(select =>
            select.addEventListener('change', (event) => this.handleEvent(event))
        );

        li.querySelectorAll('button').forEach(button => button.addEventListener('click', this));
        return li;
    }

    handleEvent(event) {
        let {target} = event;
        if (target.nodeName === "BUTTON") {
            let trigger = target.getAttribute("trigger");
            let li = target.closest('li');
            switch (trigger) {
                case "add":
                    if (!li) return;
                    li.after(this.#createItemDom({}));
                    break;
                case "del":
                    if (!li) return;
                    if (li.parentNode.childElementCount === 1) {
                        li.querySelectorAll('input,select').forEach(e => e.value = '');
                    } else {
                        li.parentNode.removeChild(li);
                    }
                    break;
                case "toggle":
                    if (this.#textarea.style.display === 'none') {
                        this.#textarea.style.display = 'block';
                        this.#description.style.display = 'block';
                        target.classList.add('textarea-showed');
                    } else {
                        this.#textarea.style.display = 'none';
                        this.#description.style.display = 'none';
                        target.classList.remove('textarea-showed');
                    }
            }
            this.saveData(event);
        } else if (target.nodeName === "INPUT") {
            if (target.value === "") {
                target.classList.add("empty-value");
            } else {
                target.classList.remove("empty-value");
            }
            this.saveData(event);
        } else if (target.nodeName === "SELECT") {
            this.saveData(event);
        }
    }

    saveData(event) {
        this.items = [];
        this.#wrapper.querySelectorAll('li').forEach(li => {
            const urlInput = li.querySelector('input[name="url"]');
            const tester = new RegExp(urlInput.getAttribute("pattern"), "i");
            const key = li.querySelector('input[name="key"]').value;
            const url = urlInput.value;
            const opt = li.querySelector('select[name="opt"]').value;
            let flag = true;
            if (key === "") {
                flag = false;
            }
            if (url === "") {
                flag = false;
            }
            if (!tester.test(url)) {
                flag = false;
            }
            if (flag)
                this.items.push({key, url, opt});
        });
        let text = this.items.map(item => item.key + '|' + item.url + '|' + item.opt).join("\n");
        if (text.endsWith('|')) text = text.slice(0, -1);
        this.#textarea.value = text;
    }
}

function debounce(func, time = 100) {
    var timer;
    return function (event) {
        if (timer) clearTimeout(timer);
        timer = setTimeout(func, time, event);
    };
}

document.addEventListener('DOMContentLoaded', _ => new KeywordItems());