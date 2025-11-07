// Navigation entre les sections
document.querySelectorAll('.nav-link').forEach(link => {
    link.addEventListener('click', function(e) {
        e.preventDefault();
        const target = this.getAttribute('href').substring(1);
        
        // Mettre à jour les liens actifs
        document.querySelectorAll('.nav-link').forEach(l => l.classList.remove('active'));
        this.classList.add('active');
        
        // Afficher la section correspondante
        document.querySelectorAll('.section').forEach(section => {
            section.classList.remove('active');
        });
        document.getElementById(target).classList.add('active');
    });
});

let filmsCache = [];
let projectsCache = [];

// Charger les films
function loadFilms(filter = 'all') {
    const grid = document.getElementById('films-grid');
    grid.innerHTML = '';
    const url = filter === 'all' ? 'api.php?action=getFilms' : `api.php?action=getFilms&category=${encodeURIComponent(filter)}`;
    fetch(url)
        .then(r => r.json())
        .then(data => {
            filmsCache = Array.isArray(data.films) ? data.films : [];
            filmsCache.forEach(film => {
                const card = document.createElement('div');
                card.className = 'content-card';
                const poster = film.image_url || '';
                card.innerHTML = `
                    <img src="${poster}" alt="${film.title}" class="card-image">
                    <div class="card-content">
                        <h3 class="card-title">${film.title}</h3>
                        <p class="card-info">${film.year || ''} • ${film.duration || ''}</p>
                        <span class="card-category">${film.category || ''}</span>
                    </div>
                `;
                card.onclick = () => openFilmModal(film);
                grid.appendChild(card);
            });
        })
        .catch(() => {
            grid.innerHTML = '<p>Impossible de charger les films.</p>';
        });
}

function openChangePasswordModal() {
    const modalBody = document.getElementById('modal-body');
    modalBody.innerHTML = `
        <h2>Changer le mot de passe</h2>
        <form id="change-password-form" style="display:grid; gap:12px; margin-top:12px;">
            <input type="password" name="oldPassword" placeholder="Ancien mot de passe" required>
            <input type="password" name="newPassword" placeholder="Nouveau mot de passe (min 6)" minlength="6" required>
            <input type="password" name="confirmPassword" placeholder="Confirmer le nouveau mot de passe" minlength="6" required>
            <button type="submit" style="padding:10px 16px; background: var(--accent-color); color:#fff; border:none; border-radius:8px; cursor:pointer;">Mettre à jour</button>
        </form>
    `;
    modal.style.display = 'block';
    const form = document.getElementById('change-password-form');
    form.onsubmit = (e) => {
        e.preventDefault();
        const data = Object.fromEntries(new FormData(form).entries());
        if (data.newPassword !== data.confirmPassword) {
            alert('Les mots de passe ne correspondent pas');
            return;
        }
        fetch('api.php?action=changePassword', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ oldPassword: data.oldPassword, newPassword: data.newPassword })
        })
        .then(r => r.json())
        .then(res => {
            if (res.success) {
                alert('Mot de passe mis à jour');
                modal.style.display = 'none';
            } else {
                alert(res.error || 'Erreur lors du changement de mot de passe');
            }
        })
        .catch(() => alert('Erreur réseau'));
    };
}

// Charger les projets
function loadProjects() {
    const container = document.getElementById('projects-grid');
    container.innerHTML = '';
    fetch('api.php?action=getProjects')
        .then(r => r.json())
        .then(data => {
            projectsCache = Array.isArray(data.projects) ? data.projects : [];
            projectsCache.forEach(project => {
                const techs = (() => { try { return JSON.parse(project.technologies || '[]'); } catch { return []; } })();
                const card = document.createElement('div');
                card.className = 'project-card';
                card.innerHTML = `
                    <div class="project-header">
                        <h3 class="project-title">${project.title}</h3>
                        <span class="project-status status-${project.status}">
                            ${project.status === 'active' ? 'En cours' : 'En pause'}
                        </span>
                    </div>
                    <p class="project-description">${project.description || ''}</p>
                    <div class="project-tech">
                        ${techs.map(tech => `<span class="tech-tag">${tech}</span>`).join('')}
                    </div>
                `;
                container.appendChild(card);
            });
        })
        .catch(() => {
            container.innerHTML = '<p>Impossible de charger les projets.</p>';
        });
}

// Filtres des films
document.querySelectorAll('.filter-btn').forEach(btn => {
    btn.addEventListener('click', function() {
        document.querySelectorAll('.filter-btn').forEach(b => b.classList.remove('active'));
        this.classList.add('active');
        const filter = this.getAttribute('data-filter');
        loadFilms(filter);
    });
});

// Recherche de films
document.getElementById('search-films').addEventListener('input', function(e) {
    const searchTerm = e.target.value.toLowerCase();
    const cards = document.querySelectorAll('#films-grid .content-card');
    
    cards.forEach(card => {
        const title = card.querySelector('.card-title').textContent.toLowerCase();
        if (title.includes(searchTerm)) {
            card.style.display = 'block';
        } else {
            card.style.display = 'none';
        }
    });
});

// Upload de fichiers
document.getElementById('file-upload').addEventListener('change', function(e) {
    const files = Array.from(e.target.files);
    uploadFiles(files);
});

function uploadFiles(files) {
    const formData = new FormData();
    files.forEach(file => {
        formData.append('files[]', file);
    });
    
    fetch('api.php?action=upload', {
        method: 'POST',
        body: formData
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            alert('Fichiers uploadés avec succès !');
            loadMedia();
        } else {
            alert('Erreur lors de l\'upload');
        }
    })
    .catch(error => {
        console.error('Erreur:', error);
        alert('Erreur lors de l\'upload');
    });
}

// Chargement des médias
function loadMedia() {
    fetch('api.php?action=getMedia')
        .then(response => response.json())
        .then(data => {
            const grid = document.getElementById('media-grid');
            grid.innerHTML = '';
            (data.media || []).forEach(item => {
                const card = document.createElement('div');
                card.className = 'content-card';
                const isImage = (item.type || '').startsWith('image/');
                const isVideo = (item.type || '').startsWith('video/');
                const mediaThumb = isImage ? item.file_path : '';
                card.innerHTML = `
                    ${isImage ? `<img src="${mediaThumb}" alt="${item.name}" class="card-image">` : `<div class="card-image" style="display:flex;align-items:center;justify-content:center;font-size:48px;">▶</div>`}
                    <div class="card-content">
                        <h3 class="card-title">${item.name}</h3>
                        <p class="card-info">${item.album || ''}</p>
                    </div>
                `;
                if (isVideo) {
                    card.style.cursor = 'pointer';
                    card.onclick = () => openVideoModal(item.file_path, item.name);
                }
                grid.appendChild(card);
            });
        });
}

// Gestion de l'admin
let isAdminLoggedIn = false;

document.getElementById('login-form').addEventListener('submit', function(e) {
    e.preventDefault();
    const password = document.getElementById('admin-password').value;
    fetch('api.php?action=login', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ password })
    })
    .then(r => r.json())
    .then(res => {
        if (res.success) {
            isAdminLoggedIn = true;
            document.getElementById('admin-login').style.display = 'none';
            document.getElementById('admin-panel').style.display = 'block';
            loadAdminStats();
            loadActivityLog();
        } else {
            alert(res.error || 'Mot de passe incorrect');
        }
    })
    .catch(() => alert('Erreur de connexion'));
});

function loadAdminStats() {
    fetch('api.php?action=getStats')
        .then(response => response.json())
        .then(data => {
            document.getElementById('stat-films').textContent = data.films || 0;
            document.getElementById('stat-media').textContent = data.media || 0;
            document.getElementById('stat-projects').textContent = data.projects || 0;
            document.getElementById('stat-storage').textContent = data.storage || '0 GB';
        })

        .catch(() => {
            // Valeurs par défaut si l'API n'est pas disponible
            document.getElementById('stat-films').textContent = filmsCache.length || 0;
            document.getElementById('stat-media').textContent = '0';
            document.getElementById('stat-projects').textContent = projectsCache.length || 0;
            document.getElementById('stat-storage').textContent = '0 GB';
        });
}

function loadActivityLog() {
    const activityLog = document.getElementById('activity-log');
    const activities = [
        { action: 'Nouveau film ajouté: Inception', time: 'Il y a 2 heures' },
        { action: 'Photo uploadée dans l\'album Vacances', time: 'Il y a 5 heures' },
        { action: 'Projet "Site E-commerce" mis à jour', time: 'Hier' },
        { action: 'Connexion admin', time: 'Il y a 2 jours' }
    ];
    
    activityLog.innerHTML = activities.map(activity => `
        <div class="activity-item">
            <p>${activity.action}</p>
            <span class="activity-time">${activity.time}</span>
        </div>
    `).join('');
}

// Fonctions admin
function openAddFilmModal() {
    const modalBody = document.getElementById('modal-body');
    modalBody.innerHTML = `
        <h2>Ajouter un film</h2>
        <form id="add-film-form" style="display:grid; gap:12px; margin-top:12px;">
            <input type="text" name="title" placeholder="Titre" required>
            <input type="text" name="category" placeholder="Catégorie (ex: action)">
            <input type="number" name="year" placeholder="Année">
            <input type="text" name="duration" placeholder="Durée (ex: 120 min)">
            <input type="url" name="image_url" placeholder="URL de l'affiche (optionnel)">
            <input type="text" name="file_path" placeholder="Chemin local ou URL vidéo (ex: uploads/films/nom.mp4 ou https://...)" required>
            <button type="submit" style="padding:10px 16px; background: var(--accent-color); color:#fff; border:none; border-radius:8px; cursor:pointer;">Enregistrer</button>
        </form>
    `;
    modal.style.display = 'block';
    const form = document.getElementById('add-film-form');
    form.onsubmit = (e) => {
        e.preventDefault();
        const data = Object.fromEntries(new FormData(form).entries());
        if (data.year) data.year = Number(data.year);
        fetch('api.php?action=addFilm', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(data)
        })
        .then(r => r.json())
        .then(res => {
            if (res.success) {
                alert('Film ajouté');
                modal.style.display = 'none';
                loadFilms();
                loadAdminStats();
            } else {
                alert(res.error || 'Erreur lors de l\'ajout');
            }
        })
        .catch(() => alert('Erreur réseau'));
    };
}

function manageUsers() {
    alert('Gestion des utilisateurs - À implémenter');
}

function viewLogs() {
    alert('Logs système - À implémenter');
}

function cleanStorage() {
    if (confirm('Voulez-vous vraiment nettoyer le stockage ?')) {
        alert('Nettoyage du stockage - À implémenter');
    }
}

// Modal
const modal = document.getElementById('modal');
const closeBtn = document.querySelector('.close');

closeBtn.onclick = function() {
    modal.style.display = 'none';
}

window.onclick = function(event) {
    if (event.target == modal) {
        modal.style.display = 'none';
    }
}

function openFilmModal(film) {
    const modalBody = document.getElementById('modal-body');
    const poster = film.image_url || '';
    modalBody.innerHTML = `
        <h2>${film.title}</h2>
        <div style="margin:16px 0">
            <video id="video-player" style="width:100%; max-height:70vh; background:#000" controls playsinline poster="${poster}">
                ${film.file_path ? `<source src="${film.file_path}">` : ''}
            </video>
        </div>
        <p><strong>Année:</strong> ${film.year || ''}</p>
        <p><strong>Durée:</strong> ${film.duration || ''}</p>
        <p><strong>Catégorie:</strong> ${film.category || ''}</p>
    `;
    modal.style.display = 'block';
}

function openVideoModal(src, title) {
    const modalBody = document.getElementById('modal-body');
    modalBody.innerHTML = `
        <h2>${title || 'Vidéo'}</h2>
        <div style="margin:16px 0">
            <video id="video-player" style="width:100%; max-height:70vh; background:#000" controls playsinline>
                <source src="${src}">
            </video>
        </div>
    `;
    modal.style.display = 'block';
}

// Gestion des albums
document.querySelectorAll('.album-card').forEach(album => {
    album.addEventListener('click', function() {
        const albumName = this.getAttribute('data-album');
        alert('Ouverture de l\'album: ' + albumName + ' - À implémenter');
    });
});

// Initialisation
document.addEventListener('DOMContentLoaded', function() {
    loadFilms();
    loadProjects();
    loadMedia();
});