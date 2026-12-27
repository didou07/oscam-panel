<?php
declare(strict_types=1);

// Servers shown on client cards (admin).

function servers_routes(): array
{
    return [
        ['GET', '/servers', 'admin', function (Panel $p): void {
            $_SESSION['back'] = '/servers';
            $edit = $p->db->one('SELECT * FROM servers WHERE id=?', [(int) ($_GET['edit'] ?? 0)]);
            view('servers', ['rows' => $p->db->all('SELECT * FROM servers ORDER BY name'), 'edit' => $edit]);
        }],
        ['POST', '/servers', 'admin', function (Panel $p, array $u): void {
            $name = mb_substr(trim(post('name')), 0, 40);
            $host = trim(post('host'));
            $id = (int) post('id');
            if ($name === '' || !preg_match('/^[A-Za-z0-9.:-]{1,253}$/D', $host)) {
                throw new UserError('Check the name and host');
            }
            if ($p->db->value('SELECT 1 FROM servers WHERE name=? AND id<>?', [$name, $id])) {
                throw new UserError(t('A server with this name already exists'));
            }
            $values = [$name, 'cccam', $host, V::int(post('port'), 1, 65535, 'Port'), ''];
            $id ? $p->db->run('UPDATE servers SET name=?,protocol=?,host=?,port=?,des_key=? WHERE id=?', [...$values, $id])
                : $p->db->run('INSERT INTO servers(name,protocol,host,port,des_key) VALUES(?,?,?,?,?)', $values);
            $p->audit($u['username'], 'server_save', $name, '', client_ip());
            flash(t('Server saved'));
            go('/servers');
        }],
        ['POST', '/servers/(\d+)/delete', 'admin', function (Panel $p, array $u, string $id): void {
            $p->db->run('DELETE FROM servers WHERE id=?', [(int) $id]);
            $p->audit($u['username'], 'server_delete', $id, '', client_ip());
            go('/servers');
        }],
    ];
}
