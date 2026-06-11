import discord
from discord.ext import commands
import requests
import asyncio
import os

BOT_TOKEN = os.getenv("BOT_TOKEN", "MTUxNDQwNTA2NDIwNTQwNjMxOA.GdQUFv.Ti1MJ8DNwqqt0JTkzw8ud8OftchpEyrHYpCN-M")
PANEL_API_URL = "https://estenpanel.ru/panel/discord_api.php"
PANEL_API_KEY = "dR7!kLpQw8"

intents = discord.Intents.default()
intents.message_content = True
intents.members = True

class EstenBot(commands.Bot):
    def __init__(self):
        super().__init__(command_prefix="/", intents=intents)
        self.user_map = {}

    async def setup_hook(self):
        await self.update_user_map()
        self.loop.create_task(self.send_pending_notifications())

    async def update_user_map(self):
        try:
            resp = requests.get(f"{PANEL_API_URL}?action=get_users&key={PANEL_API_KEY}", timeout=5)
            if resp.status_code == 200:
                data = resp.json()
                self.user_map = {str(u['discord_id']): u['id'] for u in data if u.get('discord_id')}
        except Exception as e:
            print(f"Ошибка загрузки пользователей: {e}")

    async def send_pending_notifications(self):
        await self.wait_until_ready()
        while not self.is_closed():
            try:
                resp = requests.get(f"{PANEL_API_URL}?action=get_pending_notifications&key={PANEL_API_KEY}", timeout=5)
                if resp.status_code == 200:
                    notifications = resp.json()
                    for notif in notifications:
                        discord_id = notif.get('discord_id')
                        if not discord_id:
                            continue
                        user = self.get_user(int(discord_id))
                        if user:
                            try:
                                embed = discord.Embed(title=notif['title'], description=notif['message'], color=0x5eead4)
                                await user.send(embed=embed)
                                requests.post(f"{PANEL_API_URL}?action=mark_notification_sent&key={PANEL_API_KEY}", json={"notification_id": notif['id']})
                            except:
                                pass
            except Exception as e:
                print(f"Ошибка отправки уведомлений: {e}")
            await asyncio.sleep(10)

bot = EstenBot()

@bot.tree.command(name="status", description="Проверить статус ваших заявок")
async def status(interaction: discord.Interaction):
    discord_id = str(interaction.user.id)
    if discord_id not in bot.user_map:
        await interaction.response.send_message("Ваш Discord не привязан к аккаунту. Зарегистрируйтесь на сайте и укажите Discord ID.", ephemeral=True)
        return
    user_id = bot.user_map[discord_id]
    try:
        resp = requests.get(f"{PANEL_API_URL}?action=get_application_status&user_id={user_id}&key={PANEL_API_KEY}", timeout=5)
        if resp.status_code == 200:
            data = resp.json()
            if not data:
                await interaction.response.send_message("У вас нет активных заявок.", ephemeral=True)
            else:
                msg = "**Статус ваших заявок:**\n"
                for app in data:
                    status_emoji = {"pending": "🟡", "accepted": "🟢", "rejected": "🔴"}
                    msg += f"{status_emoji.get(app['status'], '⚪')} **{app['type']}** — {app['status']}"
                    if app.get('admin_message'):
                        msg += f" ({app['admin_message']})"
                    msg += "\n"
                await interaction.response.send_message(msg, ephemeral=True)
        else:
            await interaction.response.send_message("Ошибка получения данных.", ephemeral=True)
    except Exception as e:
        await interaction.response.send_message(f"Ошибка: {e}", ephemeral=True)

@bot.tree.command(name="subscribe", description="Подписаться на уведомления")
async def subscribe(interaction: discord.Interaction):
    discord_id = str(interaction.user.id)
    if discord_id not in bot.user_map:
        await interaction.response.send_message("Ваш Discord не привязан к аккаунту.", ephemeral=True)
        return
    try:
        requests.post(f"{PANEL_API_URL}?action=subscribe&key={PANEL_API_KEY}", json={"discord_id": discord_id})
    except:
        pass
    await interaction.response.send_message("Вы подписались на уведомления!", ephemeral=True)

@bot.tree.command(name="broadcast", description="Рассылка (только админ)")
@commands.has_permissions(administrator=True)
async def broadcast(interaction: discord.Interaction, title: str, message: str):
    try:
        resp = requests.post(f"{PANEL_API_URL}?action=broadcast&key={PANEL_API_KEY}", json={"title": title, "message": message})
        if resp.status_code == 200:
            await interaction.response.send_message("Рассылка запущена.", ephemeral=True)
        else:
            await interaction.response.send_message("Ошибка.", ephemeral=True)
    except Exception as e:
        await interaction.response.send_message(f"Ошибка: {e}", ephemeral=True)

if __name__ == "__main__":
    bot.run(BOT_TOKEN)
